<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

$valid = fn (array $overrides = []) => array_merge([
    'name' => 'Ji-woo Kim',
    'email' => 'jiwoo@example.com',
    'password' => 'secret123',
    'password_confirmation' => 'secret123',
    'terms' => true,
], $overrides);

it('registers, logs in and sends a verification email', function () use ($valid) {
    Notification::fake();

    $this->postJson('/api/v1/register', $valid(), ['Accept-Language' => 'ko'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'jiwoo@example.com')
        ->assertJsonPath('data.email_verified', false)
        ->assertJsonPath('data.locale', 'ko')
        ->assertJsonPath('data.role', 'member');

    $user = User::firstWhere('email', 'jiwoo@example.com');
    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, QueuedVerifyEmail::class);
});

it('stores an explicitly chosen locale', function () use ($valid) {
    $this->postJson('/api/v1/register', $valid(['locale' => 'de']))
        ->assertJsonPath('data.locale', 'de');
});

it('validates the registration form', function (array $overrides, string $field) use ($valid) {
    $this->postJson('/api/v1/register', $valid($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'short password' => [['password' => 'abc1', 'password_confirmation' => 'abc1'], 'password'],
    'password without number' => [['password' => 'onlyletters', 'password_confirmation' => 'onlyletters'], 'password'],
    'confirmation mismatch' => [['password_confirmation' => 'other1234'], 'password'],
    'terms not accepted' => [['terms' => false], 'terms'],
    'unsupported locale' => [['locale' => 'sv'], 'locale'],
]);

it('rejects an email that is already registered', function () use ($valid) {
    User::factory()->create(['email' => 'jiwoo@example.com']);

    $this->postJson('/api/v1/register', $valid())->assertJsonValidationErrors('email');
});
