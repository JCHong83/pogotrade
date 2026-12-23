<?php

use App\Models\Company;
use App\Models\User;

it('limits public reads per IP, except for the frontend server with its key', function () {
    config(['services.frontend.key' => 'frontend-secret']);

    for ($i = 0; $i < 120; $i++) {
        $this->getJson('/api/v1/taxonomy')->assertOk();
    }
    $this->getJson('/api/v1/taxonomy')->assertTooManyRequests();
    $this->getJson('/api/v1/taxonomy', ['X-Frontend-Key' => 'wrong'])->assertTooManyRequests();
    $this->getJson('/api/v1/taxonomy', ['X-Frontend-Key' => 'frontend-secret'])->assertOk();
});

it('grants no exception while no frontend key is configured', function () {
    config(['services.frontend.key' => null]);

    for ($i = 0; $i < 120; $i++) {
        $this->getJson('/api/v1/plans', ['X-Frontend-Key' => ''])->assertOk();
    }
    $this->getJson('/api/v1/plans', ['X-Frontend-Key' => ''])->assertTooManyRequests();
});

it('keeps a separate count per limited route', function () {
    // Page-view beacons fire on every page load; they must not use up the
    // budget of the password-reset form (5 a minute).
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/stats/views', ['slug' => 'nobody'], ['User-Agent' => 'Mozilla/5.0'])->assertNoContent();
    }
    $this->postJson('/api/v1/forgot-password', ['email' => 'someone@example.com'])->assertStatus(202);
});

it('lets a Pro company re-translate everything only a few times an hour', function () {
    $user = User::factory()->create();
    $company = Company::factory()->pro()->ownedBy($user)->create();
    $this->withHeader('Referer', 'http://localhost:3000')->actingAs($user);

    for ($i = 0; $i < 3; $i++) {
        $this->postJson("/api/v1/manage/companies/{$company->id}/translate")->assertStatus(202);
    }
    $this->travel(30)->minutes();
    $this->postJson("/api/v1/manage/companies/{$company->id}/translate")->assertTooManyRequests();
});

it('caps signups per IP per day, so lists of addresses can\'t be checked quickly', function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    for ($i = 0; $i < 50; $i++) {
        $this->postJson('/api/v1/register', ['email' => "u{$i}@example.com"]);
        $this->travel(7)->seconds(); // under the per-minute limit
    }

    $this->postJson('/api/v1/register', ['email' => 'last@example.com'])->assertTooManyRequests();
});
