<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional: when VERO_ADMIN_IPS is set (comma separated IPs / CIDR ranges), the whole /admin area
 * answers "404 Not Found" to everyone else, so the login page cannot even be discovered or attacked.
 * Leave it empty to allow any IP (the login is still protected by rate limits).
 */
class RestrictAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = (array) config('vero.admin_ips', []);

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404);
        }

        return $next($request);
    }
}
