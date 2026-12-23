<?php

use App\Models\User;
use Illuminate\Support\Facades\Password;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

it('signs out other sessions when the password is reset', function () {
    $user = User::factory()->create();
    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    $this->getJson('/api/v1/user')->assertOk();

    // The owner resets the password elsewhere (e.g. after noticing a takeover).
    Password::reset(
        ['email' => $user->email, 'password' => 'newpass123', 'password_confirmation' => 'newpass123', 'token' => Password::createToken($user)],
        fn (User $u, string $password) => $u->forceFill(['password' => $password])->save(),
    );

    $this->app['auth']->forgetGuards(); // a new request loads the user afresh, as in production
    $this->getJson('/api/v1/user')->assertUnauthorized();
});
