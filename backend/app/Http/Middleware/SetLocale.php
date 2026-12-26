<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the application locale from the request's Accept-Language header,
 * so API errors, validation messages and emails come back in the user's language.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('app.supported_locales');

        $header = $request->header('Accept-Language');
        if ($header !== null) {
            // "tl" (Tagalog) is the older code some browsers send for Filipino.
            $request->headers->set('Accept-Language', preg_replace('/(?<![a-z])tl(?=[-_;,\s]|$)/i', 'fil', $header));
        }

        $locale = $header !== null ? $request->getPreferredLanguage($supported) : null;

        App::setLocale($locale ?? config('app.fallback_locale'));

        $response = $next($request);
        $response->headers->set('Content-Language', App::getLocale());

        return $response;
    }
}
