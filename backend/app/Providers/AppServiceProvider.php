<?php

namespace App\Providers;

use App\Billing\StripeEvents;
use App\Filament\AdminAuditor;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\User;
use App\Search\Ai\ClaudeSearchPlanner;
use App\Search\Ai\FakeSearchPlanner;
use App\Search\Ai\NullSearchPlanner;
use App\Search\Ai\SearchPlanner;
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

        $this->app->singleton(SearchPlanner::class, fn () => match (config('services.ai_search.driver')) {
            'claude' => new ClaudeSearchPlanner((string) config('services.anthropic.key'), (string) config('services.ai_search.model')),
            'fake' => new FakeSearchPlanner,
            default => new NullSearchPlanner,
        });

        $this->app->singleton(ImageStore::class);
    }

    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(8)->letters()->numbers()
                // bcrypt only reads the first 72 bytes: longer passwords would be cut silently.
                ->rules(['max:72', function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('validation.max.string')->translate(['max' => 72]);
                    }
                }]);

            // Refuses passwords known from breaches (Have I Been Pwned: only the first 5
            // characters of the password's SHA-1 hash leave the server). Off in tests.
            return config('auth.password_breach_check') ? $rule->uncompromised() : $rule;
        });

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

        // Signups answer "already taken" for a registered email (see docs/reviews/gdpr.md, G13):
        // a burst for typos, and a daily cap that makes checking lists of addresses slow.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(10)->by('register-minute|'.$request->ip()),
            Limit::perDay(50)->by('register-day|'.$request->ip()),
        ]);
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
        AdminAuditor::register();

        ResetPassword::createUrlUsing(fn (User $user, string $token) => "{$frontend}/{$user->locale}/reset-password?".http_build_query([
            'token' => $token,
        ]));
    }
}
