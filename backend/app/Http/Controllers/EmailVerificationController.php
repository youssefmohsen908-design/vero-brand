<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminSession;
use App\Support\DeviceAlerts;
use App\Support\EmailCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    private const SESSION_KEY = 'pending_email_user';

    public static function start(Request $request, User $user): bool
    {
        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, ['id' => $user->id, 'version' => (int) $user->session_version, 'expires' => now()->addMinutes(20)->timestamp]);

        return EmailCodes::send($user->email, EmailCodes::VERIFY, $user->id);
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['phone' => __('messages.em_pending_session')]);
        }

        return view('auth.verify-email', ['email' => $user->email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        if (EmailCodes::transport(EmailCodes::VERIFY) === null) {
            return back()->withErrors(['code' => __('messages.em_delivery_failed')]);
        }

        $user = DB::transaction(function () use ($request, $data) {
            $user = $this->pendingUser($request, true);
            if (! $user || ! EmailCodes::check($user->email, EmailCodes::VERIFY, $data['code'], $user->id)) {
                return null;
            }
            $user->forceFill([
                'email_verified_at' => now(), 'email_verified_locally' => EmailCodes::transport(EmailCodes::VERIFY) === 'local_log',
            ])->save();

            return $user;
        });
        if (! $user) {
            return back()->withErrors(['code' => __('messages.em_bad_code')]);
        }

        $request->session()->forget([self::SESSION_KEY, AdminSession::KEY, 'admin_2fa_pending']);
        Auth::login($user);
        $request->session()->regenerate(true);
        $request->session()->put('auth_version', $user->session_version);
        DeviceAlerts::handleLogin($request, $user);

        return redirect()->route('home')->with('success', __('messages.em_verified'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['phone' => __('messages.em_pending_session')]);
        }

        return self::start($request, $user) ? back()->with('success', __(EmailCodes::transport(EmailCodes::VERIFY) === 'local_log' ? 'messages.em_local_delivery' : 'messages.em_resent'))
            : back()->withErrors(['code' => __('messages.em_delivery_failed')]);
    }

    private function pendingUser(Request $request, bool $lock = false): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! is_array($pending) || ($pending['expires'] ?? 0) <= now()->timestamp) {
            return null;
        }

        $user = User::whereKey($pending['id'])->where('session_version', $pending['version'])
            ->whereNull('locked_at')->whereNotNull('email')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $user && ! $user->hasVerifiedEmail() ? $user : null;
    }
}
