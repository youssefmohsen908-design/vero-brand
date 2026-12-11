<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reached from the signed link in the new-device email. The GET only shows a button, so email scanners and
 * link previews cannot lock an account by themselves; the POST does the locking.
 */
class AccountLockController extends Controller
{
    public function show(Request $request): View
    {
        $this->target($request);

        return view('auth.account-lock', ['locked' => false]);
    }

    public function lock(Request $request): View
    {
        $user = $this->target($request);

        $user->forceFill([
            'locked_at' => now(),
            'session_version' => $user->session_version + 1, // ends every session, and this link is now used up
        ])->save();

        ActivityLog::create(['user_id' => $user->id, 'action' => 'auth.account_locked', 'subject_type' => 'User',
            'subject_id' => $user->id, 'properties' => null, 'ip_address' => $request->ip()]);

        return view('auth.account-lock', ['locked' => true]);
    }

    /** The signature (checked by the route's "signed" middleware) proves the link is ours; "v" proves it is not used yet. */
    private function target(Request $request): User
    {
        $user = User::findOrFail($request->query('user'));
        abort_unless((int) $request->query('v') === (int) $user->session_version, 403);

        return $user;
    }
}
