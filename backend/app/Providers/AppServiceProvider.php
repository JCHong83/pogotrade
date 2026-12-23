<?php

namespace App\Providers;

use App\Billing\StripeEvents;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\User;
use App\Translation\DeepLTranslator;
use App\Translation\FakeTranslator;
use App\Translation\NullTranslator;
use App\Translation\Translator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Events\WebhookReceived;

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
        $this->configureBilling();
        $this->configureRateLimits();
    }

    /** Request comes from our own Next.js server (see services.frontend.key). */
    public static function fromFrontendServer(Request $request): bool
    {
        $key = (string) config('services.frontend.key');

        return $key !== '' && hash_equals($key, (string) $request->header('X-Frontend-Key'));
    }

    private function configureRateLimits(): void
    {
        // Public directory data. Server-rendered pages all come from the frontend
        // server's IP, so they are exempt; everyone else is limited per IP.
        RateLimiter::for('public-read', fn (Request $request) => self::fromFrontendServer($request)
            ? Limit::none()
            : Limit::perMinute(120)->by($request->ip()));
    }

    /** Stripe subscriptions belong to companies; see App\Plans\Plan. */
    private function configureBilling(): void
    {
        Cashier::useCustomerModel(Company::class);
        // VAT is calculated by Stripe Tax (enable it in the Stripe dashboard).
        Cashier::calculateTaxes();
        // Keep Pro while Stripe retries a failed payment; Stripe cancels the subscription if all retries fail.
        Cashier::keepPastDueSubscriptionsActive();

        Event::listen([WebhookHandled::class, WebhookReceived::class], [StripeEvents::class, 'handle']);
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

        // Only the token: the form asks for the email address, so it never sits in a URL
        // (browser history, the website's access logs, analytics).
        ResetPassword::createUrlUsing(fn (User $user, string $token) => "{$frontend}/{$user->locale}/reset-password?".http_build_query([
            'token' => $token,
        ]));
    }
}
