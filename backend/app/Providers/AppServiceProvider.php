<?php

namespace App\Providers;

use App\Media\ImageStore;
use App\Models\User;
use App\Translation\DeepLTranslator;
use App\Translation\FakeTranslator;
use App\Translation\NullTranslator;
use App\Translation\Translator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Translator::class, fn () => match (config('services.translation.driver')) {
            'deepl' => new DeepLTranslator((string) config('services.deepl.key')),
            'fake' => new FakeTranslator,
            default => new NullTranslator,
        });

        $this->app->singleton(ImageStore::class);
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Gate::define('access-admin', fn (User $user) => $user->isPlatformAdmin());

        $this->pointAuthEmailsToFrontend();
    }

    /**
     * Links in verification and password-reset emails open the Next.js app
     * (in the user's language), which then calls the API.
     */
    private function pointAuthEmailsToFrontend(): void
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        VerifyEmail::createUrlUsing(function (User $user) use ($frontend) {
            // Relative signature: valid however the API is reached (directly or via the frontend proxy).
            $signed = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
                absolute: false,
            );

            parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

            return "{$frontend}/{$user->locale}/verify-email?".http_build_query([
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
                'expires' => $query['expires'] ?? '',
                'signature' => $query['signature'] ?? '',
            ]);
        });

        ResetPassword::createUrlUsing(fn (User $user, string $token) => "{$frontend}/{$user->locale}/reset-password?".http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));
    }
}
