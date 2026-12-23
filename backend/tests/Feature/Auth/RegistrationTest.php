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

it('refuses passwords bcrypt would cut, and known breached ones', function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $signup = fn (string $password, string $email = 'new@example.com') => $this->postJson('/api/v1/register', [
        'name' => 'New', 'email' => $email, 'password' => $password, 'password_confirmation' => $password, 'terms' => true,
    ]);

    $signup(str_repeat('a1', 36).'é')->assertJsonValidationErrors('password'); // 73 bytes, 73 characters
    $signup(str_repeat('ü', 36).'a1')->assertJsonValidationErrors('password'); // only 38 characters, but 74 bytes

    // Have I Been Pwned answers with hash suffixes; only the 5-character prefix is sent.
    config(['auth.password_breach_check' => true]);
    $hash = strtoupper(sha1('letmein123'));
    Http::fake(['api.pwnedpasswords.com/range/'.substr($hash, 0, 5) => Http::response(substr($hash, 5).":4000\r\n")]);
    $signup('letmein123')->assertJsonValidationErrors('password');
    Http::assertSent(fn ($request) => ! str_contains($request->url(), substr($hash, 5)));

    $signup('a-sound-passphrase-42', 'fine@example.com')->assertCreated();
});
