<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

/** Turn the frontend link from the email into the API path the frontend calls. */
function apiPathFromEmailLink(string $link): string
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

    return "/api/v1/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}";
}

function verificationLinkFor(User $user): string
{
    return (new VerifyEmail)->toMail($user)->actionUrl;
}

it('points the email link to the frontend in the user language', function () {
    $user = User::factory()->unverified()->create(['locale' => 'nl']);

    expect(verificationLinkFor($user))->toStartWith('http://localhost:3000/nl/verify-email?id=');
});

it('verifies the email from the link, without being logged in', function () {
    $user = User::factory()->unverified()->create();

    $this->getJson(apiPathFromEmailLink(verificationLinkFor($user)))->assertOk();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects a tampered link', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $path = str_replace("/verify/{$user->id}/", "/verify/{$other->id}/", apiPathFromEmailLink(verificationLinkFor($user)));

    $this->getJson($path)->assertForbidden();
    expect($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects an expired link', function () {
    $user = User::factory()->unverified()->create();
    $path = apiPathFromEmailLink(verificationLinkFor($user));

    $this->travel(61)->minutes();

    $this->getJson($path)->assertForbidden();
});

it('resends the verification email', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->postJson('/api/v1/email/verification-notification')->assertAccepted();

    Notification::assertSentTo($user, QueuedVerifyEmail::class);
});

it('sends emails in the user language', function () {
    $user = User::factory()->unverified()->create(['locale' => 'it']);

    $mail = (new QueuedVerifyEmail)->locale($user->preferredLocale());

    expect($user->preferredLocale())->toBe('it')
        ->and($mail->locale)->toBe('it');
});
