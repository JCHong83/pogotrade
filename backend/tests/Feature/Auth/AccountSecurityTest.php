<?php

use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->user = User::factory()->create(['email' => 'alice@acme.example', 'locale' => 'de']);
});

/** The API path behind the link in the verification email. */
function confirmationPath(User $user): string
{
    parse_str((string) parse_url((new VerifyEmail)->toMail($user)->actionUrl, PHP_URL_QUERY), $q);

    return "/api/v1/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}";
}

it('changes the email address once the new inbox confirms it', function () {
    Notification::fake();

    $this->actingAs($this->user)->putJson('/api/v1/user/email', ['email' => 'alice@new.example', 'password' => 'wrong'])
        ->assertJsonValidationErrors('password');
    $this->putJson('/api/v1/user/email', ['email' => 'alice@new.example', 'password' => 'password'])
        ->assertAccepted()->assertJsonPath('data.pending_email', 'alice@new.example');

    // The link goes to the new address; the account keeps the old one until it's opened.
    Notification::assertSentTo($this->user, QueuedVerifyEmail::class, function ($n) {
        expect($this->user->fresh()->routeNotificationForMail($n))->toBe('alice@new.example');

        return true;
    });
    expect($this->user->fresh()->email)->toBe('alice@acme.example');
    Password::createToken($this->user->fresh()); // a reset link for the old address

    $path = confirmationPath($this->user->fresh());
    auth()->forgetGuards();
    $this->getJson($path)->assertOk();

    $user = $this->user->fresh();
    expect($user->email)->toBe('alice@new.example')
        ->and($user->pending_email)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', 'alice@acme.example')->exists())->toBeFalse();

    // The old address hears about it, with the new one masked.
    Notification::assertSentTo(new AnonymousNotifiable, AccountSecurityNotice::class, function (AccountSecurityNotice $n, array $channels, AnonymousNotifiable $to) {
        expect($to->routes['mail'])->toBe('alice@acme.example')
            ->and($n->kind)->toBe('email_changed')
            ->and(AccountSecurityNotice::mask((string) $n->newEmail))->toBe('a***@new.example');

        return true;
    });
});

it('refuses an address in use, and drops the change if someone takes it meanwhile', function () {
    Notification::fake();
    User::factory()->create(['email' => 'taken@acme.example']);

    $this->actingAs($this->user)->putJson('/api/v1/user/email', ['email' => 'taken@acme.example', 'password' => 'password'])
        ->assertJsonValidationErrors('email');
    $this->putJson('/api/v1/user/email', ['email' => 'alice@acme.example', 'password' => 'password'])
        ->assertJsonValidationErrors('email'); // the same address

    $this->putJson('/api/v1/user/email', ['email' => 'late@acme.example', 'password' => 'password'])->assertAccepted();
    $path = confirmationPath($this->user->fresh());
    User::factory()->create(['email' => 'late@acme.example']);

    $this->getJson($path)->assertConflict();
    expect($this->user->fresh()->only('email', 'pending_email'))->toBe(['email' => 'alice@acme.example', 'pending_email' => null]);
});

it('can cancel a pending change, which voids its link', function () {
    Notification::fake();
    $this->actingAs($this->user)->putJson('/api/v1/user/email', ['email' => 'alice@new.example', 'password' => 'password'])->assertAccepted();
    $path = confirmationPath($this->user->fresh());

    $this->deleteJson('/api/v1/user/email')->assertOk()->assertJsonPath('data.pending_email', null);

    $this->getJson($path)->assertForbidden();
    expect($this->user->fresh()->email)->toBe('alice@acme.example');
});

it('changes the password with the current one, and signs out other devices', function () {
    Notification::fake();
    DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    $this->actingAs($this->user)->putJson('/api/v1/user/password', [
        'current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
    ])->assertJsonValidationErrors('current_password');

    $this->putJson('/api/v1/user/password', [
        'current_password' => 'password', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
    ])->assertOk();

    expect(Hash::check('newpass123', $this->user->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'phone')->exists())->toBeFalse();
    Notification::assertSentTo($this->user, AccountSecurityNotice::class, fn ($n) => $n->kind === 'password_changed');
});

it('words the notices in the account language', function () {
    $mail = (new AccountSecurityNotice('password_changed'))->locale('de');
    app()->setLocale('de');

    expect($mail->toMail($this->user)->subject)->toContain('Passwort');
});
