<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser-side protections to every response:
 * Content-Security-Policy (nonce based scripts), clickjacking protection, MIME sniffing
 * protection, referrer policy, permissions policy and (in production) HSTS.
 * Pages for signed-in users and the whole admin area are never cached by browsers/proxies.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        Vite::useCspNonce($nonce);
        View::share('cspNonce', $nonce);

        /** @var Response $response */
        $response = $next($request);

        // The Vite dev server (local development only) needs looser rules.
        $dev = app()->environment('local') && is_file(public_path('hot'));
        $script = $dev ? "'self' 'unsafe-inline' http: https:" : "'self' 'nonce-{$nonce}'";
        $connect = $dev ? "'self' http: https: ws: wss:" : "'self'";

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src {$script}",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: https:",
            "font-src 'self' data:",
            "connect-src {$connect}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ] + ($dev ? [] : [10 => 'upgrade-insecure-requests']));

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        if ($request->isSecure() && app()->environment('production')) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $name => $value) {
            // A response that already set its own, stricter policy keeps it (payment receipts: "default-src 'none'; sandbox").
            if ($name === 'Content-Security-Policy' && $response->headers->has($name)) {
                continue;
            }
            $response->headers->set($name, $value);
        }

        if ($request->user() || $request->is('admin', 'admin/*', 'login', 'register', 'checkout', 'orders/*', 'profile*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
