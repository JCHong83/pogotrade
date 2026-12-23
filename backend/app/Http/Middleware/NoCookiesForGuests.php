<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitors get the session and CSRF cookies only once they need them: when the
 * website asks for a CSRF token (/sanctum/csrf-cookie) before signing in or
 * sending a form. Any other API call without a session cookie (the "am I
 * signed in?" check on page load, page-view counts) gets a throwaway session:
 * nothing is stored and no cookie is set. The privacy policy says so.
 */
class NoCookiesForGuests
{
    public function handle(Request $request, Closure $next): Response
    {
        $sessionCookie = (string) config('session.cookie');
        if (! $request->is('api/*') || $request->cookies->has($sessionCookie)) {
            return $next($request);
        }

        // Before the session starts: kept in memory for this request only.
        config(['session.driver' => 'array']);

        $response = $next($request);

        foreach ($response->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), [$sessionCookie, 'XSRF-TOKEN'], true)) {
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        return $response;
    }
}
