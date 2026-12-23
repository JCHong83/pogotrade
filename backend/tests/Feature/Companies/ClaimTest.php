<?php

use App\Claims\ClaimService;
use App\Enums\ClaimStatus;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Notifications\ClaimDecided;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->company = (new CompanyImporter('test'))->import([
        'external_id' => '1', 'name' => 'Acme Robotics', 'country' => 'DE', 'sector' => 'industrial_machinery',
        'website' => 'https://www.acme-robotics.de', 'description' => 'Roboter.',
    ])['company'];
});

it('finds unclaimed companies by name or website', function () {
    $this->actingAs(User::factory()->create());

    $this->getJson('/api/v1/claims/search?q=acme')->assertOk()->assertJsonPath('data.0.slug', 'acme-robotics');
    $this->getJson('/api/v1/claims/search?q=https://acme-robotics.de/about')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/claims/search?q=100%')->assertOk()->assertJsonCount(0, 'data');
});

it('hands the profile over at once to someone with an email on the company domain', function () {
    $user = User::factory()->create(['email' => 'jane@sales.acme-robotics.de']);
    $this->actingAs($user);

    $this->getJson('/api/v1/claims/acme-robotics')->assertOk()->assertJsonPath('data.instant', true);
    $this->postJson('/api/v1/claims/acme-robotics')
        ->assertCreated()
        ->assertJsonPath('data.company_id', $this->company->id);

    expect($this->company->refresh()->isClaimed())->toBeTrue()
        ->and($this->company->roleOf($user)?->value)->toBe('owner');

    $this->getJson("/api/v1/manage/companies/{$this->company->id}")->assertOk();
    $this->getJson('/api/v1/companies/acme-robotics')->assertJsonPath('data.claimed', true);
});

it('sends anyone else to review, and the team decides', function () {
    $user = User::factory()->create(['email' => 'jane@gmail.com']);
    $this->actingAs($user);

    $this->getJson('/api/v1/claims/acme-robotics')->assertJsonPath('data.instant', false);
    $this->postJson('/api/v1/claims/acme-robotics', ['message' => 'too short'])->assertJsonValidationErrors('message');
    $this->postJson('/api/v1/claims/acme-robotics', ['message' => 'I am the managing director of Acme Robotics.'])
        ->assertStatus(202);
    $this->postJson('/api/v1/claims/acme-robotics', ['message' => 'I am the managing director of Acme Robotics.'])
        ->assertJsonValidationErrors('company');

    expect($this->company->refresh()->isClaimed())->toBeFalse();

    $claim = CompanyClaim::sole();
    $this->artisan('claims:review', ['claim' => $claim->id, '--approve' => true])->assertSuccessful();

    expect($this->company->refresh()->isClaimed())->toBeTrue()
        ->and($claim->refresh()->status)->toBe(ClaimStatus::Approved);
    Notification::assertSentTo($user, ClaimDecided::class);
});

it('declines the other requests once a company is claimed', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $claims = app(ClaimService::class);

    $a = $claims->requestReview($first, $this->company, 'I work at Acme Robotics as CEO.');
    $b = $claims->requestReview($second, $this->company, 'I work at Acme Robotics as COO.');
    $claims->approve($a);

    expect($b->refresh()->status)->toBe(ClaimStatus::Rejected);
    Notification::assertSentTo($second, ClaimDecided::class);

    $this->actingAs(User::factory()->create(['email' => 'x@acme-robotics.de']))
        ->postJson('/api/v1/claims/acme-robotics')->assertJsonValidationErrors('company');
});

it('requires a verified email', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->getJson('/api/v1/claims/acme-robotics')->assertForbidden();
});

it('only offers published companies', function () {
    Company::query()->update(['status' => 'draft']);
    $this->actingAs(User::factory()->create())->getJson('/api/v1/claims/acme-robotics')->assertNotFound();
});
