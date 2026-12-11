<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a session when its account was locked, or when its session version changed (every session ends
 * on lock or on password reset). Runs on every web request, so locking takes effect immediately.
 */
class EnforceAccountState
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->locked_at !== null || (int) $request->session()->get('auth_version', 0) !== (int) $user->session_version)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $target = $request->is('admin', 'admin/*') ? route('admin.login') : route('login');

            return redirect($target)->withErrors(['phone' => __('messages.em_locked_login')]);
        }
        // A session from the local log must not survive switching to real account mail.
        if ($user?->email_verified_locally && ! $user->hasVerifiedEmail()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['phone' => __('messages.em_not_verified')]);
        }

        return $next($request);
    }
}
