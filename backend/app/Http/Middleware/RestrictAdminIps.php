<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/** The admin panel answers only from ADMIN_ALLOWED_IPS (IPs or CIDR ranges), when set. */
class RestrictAdminIps
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = (array) config('auth.admin_allowed_ips');

        abort_if($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed), 404);

        return $next($request);
    }
}
