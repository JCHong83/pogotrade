<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh) Safari/605.1.15');
    $this->company = Company::factory()->published()->create();
});

function statsRow(Company $company): ?object
{
    return DB::table('company_daily_stats')->where('company_id', $company->id)->first();
}

it('counts a visitor once per day', function () {
    $this->postJson('/api/v1/stats/views', ['slug' => $this->company->slug])->assertNoContent();
    $this->postJson('/api/v1/stats/views', ['slug' => $this->company->slug])->assertNoContent();
    expect(statsRow($this->company)->profile_views)->toBe(1);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->postJson('/api/v1/stats/views', ['slug' => $this->company->slug]);
    expect(statsRow($this->company)->profile_views)->toBe(2);

    $this->travel(1)->days();
    $this->postJson('/api/v1/stats/views', ['slug' => $this->company->slug]);
    expect(DB::table('company_daily_stats')->where('company_id', $this->company->id)->sum('profile_views'))->toEqual(3);
});

it('ignores crawlers, the company\'s own team and unpublished companies', function () {
    $this->withHeader('User-Agent', 'Googlebot/2.1')->postJson('/api/v1/stats/views', ['slug' => $this->company->slug]);
    expect(statsRow($this->company))->toBeNull();

    $owner = User::factory()->create();
    $this->company->members()->attach($owner, ['role' => 'owner']);
    $this->withHeader('User-Agent', 'Mozilla/5.0')->actingAs($owner)->postJson('/api/v1/stats/views', ['slug' => $this->company->slug])->assertNoContent();
    expect(statsRow($this->company))->toBeNull();

    $draft = Company::factory()->create();
    $this->postJson('/api/v1/stats/views', ['slug' => $draft->slug])->assertNoContent();
    expect(statsRow($draft))->toBeNull();
});

it('counts search appearances for every company on the page', function () {
    $other = Company::factory()->published()->create();

    $this->postJson('/api/v1/stats/appearances', ['slugs' => [$this->company->slug, $other->slug, 'nope']])->assertNoContent();
    $this->postJson('/api/v1/stats/appearances', ['slugs' => [$this->company->slug]])->assertNoContent();

    expect(statsRow($this->company)->search_appearances)->toBe(1)
        ->and(statsRow($other)->search_appearances)->toBe(1)
        ->and(statsRow($other)->profile_views)->toBe(0);
});
