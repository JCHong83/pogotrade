<?php

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

it('sends a reset link pointing to the frontend', function () {
    Notification::fake();
    $user = User::factory()->create(['locale' => 'es']);

    $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertAccepted();

    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $n) use ($user) {
        expect($n->toMail($user)->actionUrl)->toStartWith('http://localhost:3000/es/reset-password?token=')
            ->not->toContain('email')->not->toContain(urlencode($user->email)); // never in a URL (logs, analytics)

        return true;
    });
});

it('gives the same answer for unknown emails', function () {
    Notification::fake();

    $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@example.com'])->assertAccepted();

    Notification::assertNothingSent();
});

it('resets the password with a valid token', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);

    $token = null;
    Notification::assertSentTo($user, QueuedResetPassword::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newsecret1',
        'password_confirmation' => 'newsecret1',
    ])->assertOk();

    expect(Hash::check('newsecret1', $user->fresh()->password))->toBeTrue();
});

it('logs out the current session after a reset and allows logging in again', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);

    $token = null;
    Notification::assertSentTo($user, QueuedResetPassword::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newsecret1',
        'password_confirmation' => 'newsecret1',
    ])->assertOk();
    $this->assertGuest('web');

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'newsecret1'])->assertOk();
});

it('rejects an invalid token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/reset-password', [
        'token' => 'invalid',
        'email' => $user->email,
        'password' => 'newsecret1',
        'password_confirmation' => 'newsecret1',
    ])->assertJsonValidationErrors('email');
});
