<?php

namespace App\Http\Middleware;

use App\Support\AdminSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets any staff-level account (staff, manager, admin) into the admin area. */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) $request->user()?->isStaff(), 403);

        if (! AdminSession::valid($request)) {
            $request->session()->forget(AdminSession::KEY);

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
