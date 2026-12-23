<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

it('logs in with valid credentials', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);

    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong password with a localized message', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'], ['Accept-Language' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', __('auth.failed', [], 'fr'));

    $this->assertGuest();
});

it('locks out after too many failed attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(429);
    $this->assertGuest();
});

it('limits failures per email even when every attempt comes from another IP', function () {
    $user = User::factory()->create();

    foreach (range(1, LoginRequest::MAX_EMAIL_ATTEMPTS) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable();
    }

    // Even the right password, from a fresh IP, waits until the window passes.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests();
    $this->assertGuest();

    $this->travel(LoginRequest::EMAIL_DECAY + 1)->seconds();
    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
});

it('returns the current user and logs out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/user')->assertOk()->assertJsonPath('data.email', $user->email);
    $this->postJson('/api/v1/logout')->assertNoContent();
    $this->assertGuest('web');
});

it('updates the name and language', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson('/api/v1/user', ['name' => 'New Name', 'locale' => 'pl'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name')
        ->assertJsonPath('data.locale', 'pl');

    $this->patchJson('/api/v1/user', ['locale' => 'xx'])->assertJsonValidationErrors('locale');
});

it('only lets platform admins through the admin gate', function () {
    expect(User::factory()->create()->can('access-admin'))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('access-admin'))->toBeTrue();
});
