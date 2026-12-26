<?php

use App\Models\Company;
use App\Models\User;
use App\Search\Ai\AiSearchFailed;
use App\Search\Ai\ClaudeSearchPlanner;
use App\Search\Ai\SearchPlan;
use App\Search\Ai\SearchPlanner;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Meilisearch\Client;

// Searches run against the real Meilisearch (a "testing_" index); the AI is the
// fake planner (one group per "+"-separated part) unless a test binds another.

beforeEach(function () {
    config(['scout.driver' => 'meilisearch']);
    $this->artisan('scout:sync-index-settings')->assertSuccessful();
    waitForSearchIndex();

    $this->roaster = Company::factory()->published()->create([
        'name' => 'Seoul Bean Roasters', 'country' => 'KR', 'sector' => 'agriculture_food',
        'source_locale' => 'ko', 'description' => ['ko' => '스페셜티 커피 원두를 로스팅합니다.', 'en' => 'Specialty coffee roasting.'],
    ]);
    $this->machines = Company::factory()->published()->create([
        'name' => 'Brema Macchine', 'country' => 'IT', 'sector' => 'industrial_machinery',
        'source_locale' => 'it', 'description' => ['it' => 'Macchine per espresso professionali.', 'en' => 'Professional espresso machines.'],
    ]);
    $this->cups = Company::factory()->published()->create([
        'name' => 'Papier Becher GmbH', 'country' => 'DE', 'sector' => 'consumer_goods',
        'source_locale' => 'de', 'description' => ['de' => 'Kaffeebecher aus Papier.', 'en' => 'Paper coffee cups.'],
    ]);
    $this->otherCoffee = Company::factory()->published()->create([
        'name' => 'Kyoto Coffee Works', 'country' => 'JP', 'sector' => 'agriculture_food',
        'source_locale' => 'ja', 'description' => ['ja' => 'コーヒー豆の焙煎。', 'en' => 'Coffee roasting in Kyoto.'],
    ]);
    waitForSearchIndex();

    $this->user = User::factory()->create();
    $this->company = Company::factory()->pro()->ownedBy($this->user)->create();
});

afterEach(function () {
    app(Client::class)->deleteIndex('testing_companies');
});

it('finds complementary kinds of companies in one search, taking turns', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/v1/ai-search', ['q' => 'coffee roasting + espresso machines + paper cups'])
        ->assertOk();

    // One of each kind first (both coffee roasters match the first group), not all roasters first.
    $slugs = $response->json('data.*.slug');
    expect($slugs[0])->toBeIn([$this->roaster->slug, $this->otherCoffee->slug])
        ->and($slugs[1])->toBe($this->machines->slug)
        ->and($slugs[2])->toBe($this->cups->slug)
        ->and($slugs)->toHaveCount(4);
    $response->assertJsonPath('meta.remaining', 299);
});

it('applies the filters the AI chose', function () {
    app()->instance(SearchPlanner::class, new class implements SearchPlanner
    {
        public function plan(string $query, string $locale): ?SearchPlan
        {
            return SearchPlan::fromArray(['groups' => [
                ['label' => 'Coffee in Japan', 'terms' => ['coffee'], 'sectors' => ['agriculture_food'], 'countries' => ['JP'], 'sizes' => []],
            ]]);
        }
    });

    $this->actingAs($this->user)->postJson('/api/v1/ai-search', ['q' => 'Japanese coffee roasters'])
        ->assertOk()
        ->assertJsonPath('data.*.slug', [$this->otherCoffee->slug]);
});

it('counts new searches only, and stops at the monthly allowance', function () {
    $search = fn (string $q) => $this->actingAs($this->user)->postJson('/api/v1/ai-search', ['q' => $q]);

    $search('espresso machines')->assertOk();
    $search('  Espresso   MACHINES ')->assertOk(); // the same search: the plan is reused, nothing counted
    expect(DB::table('ai_search_usage')->where('company_id', $this->company->id)->value('searches'))->toBe(1);

    DB::table('ai_search_usage')->where('company_id', $this->company->id)->update(['searches' => 300]);
    $search('paper cups')->assertStatus(429)->assertJsonPath('reason', 'limit');
    // A recent search still works: it costs nothing.
    $search('espresso machines')->assertOk();
});

it('is for members of Pro companies only', function () {
    $free = User::factory()->create();
    Company::factory()->ownedBy($free)->create();

    $this->postJson('/api/v1/ai-search', ['q' => 'coffee'])->assertUnauthorized();
    $this->actingAs($free)->postJson('/api/v1/ai-search', ['q' => 'coffee'])
        ->assertForbidden()->assertJsonPath('reason', 'plan');

    expect($this->actingAs($free)->getJson('/api/v1/user')->json('data.ai_search'))->toBe(['available' => false, 'remaining' => null])
        ->and($this->actingAs($this->user)->getJson('/api/v1/user')->json('data.ai_search'))->toBe(['available' => true, 'remaining' => 300]);

    // A suspended Pro company doesn't count.
    $this->company->forceFill(['suspended_at' => now()])->save();
    $this->actingAs($this->user)->postJson('/api/v1/ai-search', ['q' => 'coffee'])->assertForbidden();
});

it('charges nothing when the AI fails', function () {
    app()->instance(SearchPlanner::class, new class implements SearchPlanner
    {
        public function plan(string $query, string $locale): ?SearchPlan
        {
            throw new AiSearchFailed('down');
        }
    });

    $this->actingAs($this->user)->postJson('/api/v1/ai-search', ['q' => 'coffee'])
        ->assertStatus(503)->assertJsonPath('reason', 'failed');
    expect(DB::table('ai_search_usage')->count())->toBe(0);
});

it('keeps only values the directory knows from the AI plan', function () {
    $plan = SearchPlan::fromArray(['groups' => [
        ['label' => 'A', 'terms' => ['  coffee  ', 'coffee', '', 42], 'sectors' => ['agriculture_food', 'space_travel'], 'countries' => ['JP', 'US'], 'sizes' => ['11-50', 'huge']],
        ['label' => 'Empty', 'terms' => [], 'sectors' => [], 'countries' => [], 'sizes' => []],
        'not a group',
        ['label' => 'B'], ['label' => 'C', 'terms' => ['c']], ['label' => 'D', 'terms' => ['d']], ['label' => 'E', 'terms' => ['e']], ['label' => 'F', 'terms' => ['f']],
    ]]);

    expect($plan->groups[0])->toBe(['label' => 'A', 'terms' => ['coffee'], 'sectors' => ['agriculture_food'], 'countries' => ['JP'], 'sizes' => ['11-50']])
        // Groups without words or filters are dropped; the first four valid ones are kept.
        ->and(array_column($plan->groups, 'label'))->toBe(['A', 'C', 'D', 'E']);
});

/** A planner whose HTTP calls get the given canned API responses; requests sent land in $sent. */
function cannedPlanner(string $model, array $responses, array &$sent): ClaudeSearchPlanner
{
    $stack = HandlerStack::create(new MockHandler(array_map(
        fn (array $body) => new Response(200, ['Content-Type' => 'application/json'], json_encode($body + [
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $model,
            'stop_sequence' => null, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 80],
        ])),
        $responses,
    )));
    $stack->push(Middleware::history($sent));

    return new ClaudeSearchPlanner('test-key', $model, new GuzzleClient(['handler' => $stack]));
}

function planAnswer(array $groups): array
{
    return [
        'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
            ['type' => 'text', 'text' => json_encode(['groups' => $groups])],
        ],
        'stop_reason' => 'end_turn',
    ];
}

it('asks Claude Haiku for a structured plan', function () {
    $sent = [];
    $planner = cannedPlanner('claude-haiku-5-5', [
        // Haiku may change an allowed value's capitalization.
        planAnswer([['label' => 'Coffee roasters', 'terms' => ['coffee roaster', '커피 로스터리'], 'sectors' => ['Agriculture_food'], 'countries' => ['kr'], 'sizes' => []]]),
        ['content' => [], 'stop_reason' => 'refusal'],
    ], $sent);

    $plan = $planner->plan('Korean coffee roasters for my café', 'en');

    expect($plan->groups[0]['terms'])->toBe(['coffee roaster', '커피 로스터리'])
        ->and($plan->groups[0]['sectors'])->toBe(['agriculture_food'])
        ->and($plan->groups[0]['countries'])->toBe(['KR']);
    $request = $sent[0]['request'];
    $body = json_decode((string) $request->getBody(), true);
    expect($body['model'])->toBe('claude-haiku-5-5')
        // Haiku has no server-side fallback: the request must not ask for it.
        ->and($body)->not->toHaveKey('fallbacks')
        ->and($request->getHeaderLine('anthropic-beta'))->not->toContain('server-side-fallback')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['schema']['properties']['groups']['items']['properties']['countries']['items']['enum'])->toContain('JP', 'DE')
        ->and($body['messages'][0]['content'])->toContain('<search>')
        ->and($body['system'][0]['text'])->toContain('industrial_machinery');

    // A refusal (or any other stop) gives no plan.
    expect(fn () => $planner->plan('something', 'en'))->toThrow(AiSearchFailed::class);
});

it('asks for refusal fallbacks on models that offer them', function () {
    $sent = [];
    $planner = cannedPlanner('claude-opus-5-5', [planAnswer([['label' => 'A', 'terms' => ['a'], 'sectors' => [], 'countries' => [], 'sizes' => []]])], $sent);

    $planner->plan('anything', 'en');

    expect(json_decode((string) $sent[0]['request']->getBody(), true)['fallbacks'])->toBe('default')
        ->and($sent[0]['request']->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01');
});
