<?php

use App\Enums\CompanyRole;
use App\Enums\ConversationStatus;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->owner = User::factory()->create();
    $this->company = Company::factory()->published()->ownedBy($this->owner)->create(['claimed_at' => now(), 'city' => null]);
});

function contactRequest(Company $from, Company $to, array $attributes = []): Conversation
{
    $conversation = new Conversation(['purpose' => 'buying', 'subject' => 'Parts for our line']);
    $conversation->initiator()->associate($from);
    $conversation->recipient()->associate($to);
    $conversation->forceFill($attributes)->save();

    return $conversation;
}

it('shows visibility, inbox, completeness, team and plan', function () {
    DB::table('company_daily_stats')->insert([
        ['company_id' => $this->company->id, 'date' => now()->toDateString(), 'profile_views' => 5, 'search_appearances' => 40],
        ['company_id' => $this->company->id, 'date' => now()->subDays(29)->toDateString(), 'profile_views' => 2, 'search_appearances' => 0],
        ['company_id' => $this->company->id, 'date' => now()->subDays(45)->toDateString(), 'profile_views' => 3, 'search_appearances' => 10],
    ]);
    $sender = Company::factory()->published()->create(['name' => 'Hanbit']);
    contactRequest($sender, $this->company);
    contactRequest($sender, $this->company, ['status' => ConversationStatus::Declined, 'created_at' => now()->subDays(40)]);
    contactRequest($this->company, Company::factory()->published()->create()); // sent: one active thread per pair

    $response = $this->actingAs($this->owner)->getJson("/api/v1/manage/companies/{$this->company->id}/dashboard")->assertOk();

    $response->assertJsonCount(30, 'data.stats.days')
        ->assertJsonPath('data.stats.days.29.profile_views', 5)
        ->assertJsonPath('data.stats.totals', ['profile_views' => 7, 'search_appearances' => 40, 'contact_requests' => 1])
        ->assertJsonPath('data.stats.previous', ['profile_views' => 3, 'search_appearances' => 10, 'contact_requests' => 1])
        ->assertJsonPath('data.inbox.requests', 1)
        ->assertJsonPath('data.inbox.recent_requests.0.company.name', 'Hanbit')
        ->assertJsonPath('data.team.members', 1)
        ->assertJsonPath('data.plan.key', 'free')
        ->assertJsonPath('data.plan.usage.daily_requests', ['used' => 1, 'limit' => 20])
        ->assertJsonPath('data.company.role', 'owner');

    $checks = collect($response->json('data.completeness.checks'))->keyBy('key');
    expect($checks['city']['done'])->toBeFalse()
        ->and($checks['claimed']['done'])->toBeTrue()
        ->and($response->json('data.completeness.score'))->toBe($this->company->completeness());
});

it('is only for the company\'s team', function () {
    $this->actingAs(User::factory()->create())
        ->getJson("/api/v1/manage/companies/{$this->company->id}/dashboard")->assertForbidden();

    $member = User::factory()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $this->actingAs($member)->getJson("/api/v1/manage/companies/{$this->company->id}/dashboard")
        ->assertOk()
        ->assertJsonPath('data.team.invitations', null);
});
