<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Failed attempts per minute for one email from one IP. */
    public const MAX_ATTEMPTS = 5;

    /**
     * Failed attempts for one email from anywhere, per EMAIL_DECAY seconds. The
     * IP can be forged (X-Forwarded-For) or rotated, so this one ignores it;
     * it's generous so that strangers can't easily lock the real user out.
     */
    public const MAX_EMAIL_ATTEMPTS = 20;

    public const EMAIL_DECAY = 900;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }

    /**
     * Attempt to log in, within MAX_ATTEMPTS a minute per email and IP and
     * MAX_EMAIL_ATTEMPTS per EMAIL_DECAY seconds per email.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $limits = [
            $this->throttleKey() => [self::MAX_ATTEMPTS, 60],
            $this->emailThrottleKey() => [self::MAX_EMAIL_ATTEMPTS, self::EMAIL_DECAY],
        ];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout($this));
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
                ])->status(429);
            }
        }

        if (! Auth::guard('web')->attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            foreach ($limits as $key => [, $decay]) {
                RateLimiter::hit($key, $decay);
            }

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        foreach (array_keys($limits) as $key) {
            RateLimiter::clear($key);
        }
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    private function emailThrottleKey(): string
    {
        return 'login-email|'.Str::transliterate(Str::lower($this->string('email')));
    }
}
