<?php

use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\NoCookiesForGuests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\QueryFailed;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Private channels are authorized at /api/broadcasting/auth with the Sanctum session,
    // reached through the Next.js proxy like the rest of the API.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so the locale is set before auth and for every error response.
        $middleware->append(SetLocale::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(NoCookiesForGuests::class);

        // Cookie-based sessions for requests coming from the Next.js frontend.
        $middleware->statefulApi();
        // Anonymous page-view counts: no session, so no CSRF token (NoCookiesForGuests).
        $middleware->validateCsrfTokens(except: ['api/v1/stats/*']);

        $middleware->alias(['plan.feature' => EnsurePlanFeature::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reports to Sentry when SENTRY_LARAVEL_DSN is set; does nothing otherwise.
        Integration::handles($exceptions);

        // Logs and Sentry get database errors without the values (personal data).
        $exceptions->map(QueryException::class, fn (QueryException $e) => QueryFailed::from($e));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => __('api.unauthenticated')], 401)
            : null);
    })->create();
