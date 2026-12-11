<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anti-bot check for public forms without any third-party service:
 * a hidden honeypot field that humans never fill, and an encrypted timestamp that proves
 * the form was open for at least a few seconds. (For stronger protection add Cloudflare
 * Turnstile or hCaptcha later - see docs/SECURITY-HARDENING.md.)
 */
class HumanCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('vero.human_check') || ! $request->isMethod('post')) {
            return $next($request);
        }

        try {
            $issued = (int) Crypt::decryptString((string) $request->input('_hc'));
        } catch (\Throwable) {
            $issued = 0;
        }
        $age = time() - $issued;

        if ($request->filled('website') || $issued === 0 || $age < 3 || $age > 21600) {
            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['human' => __('messages.human_failed')]);
        }

        return $next($request);
    }
}
