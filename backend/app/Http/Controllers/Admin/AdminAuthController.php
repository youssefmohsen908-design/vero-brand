<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminSession;
use App\Mail\NoticeMail;
use App\Models\User;
use App\Support\EmailCodes;
use App\Models\ActivityLog;
use App\Support\MailDelivery;
use App\Support\Phone;
use App\Support\DeviceAlerts;
use App\Support\PhoneLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (AdminSession::valid($request)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        // Same message for a wrong name / phone / password and for a customer account, so the form
        // never reveals which accounts exist or which of them are customers.
        $fail = fn () => back()->withErrors(['phone' => __('admin.msg_login_failed')])->onlyInput('name', 'phone');

        $user = PhoneLogin::resolve($data['name'], $data['phone'], $data['password']);

        if (! $user) {
            // Audit trail for failed staff logins: the attempted phone is logged, never the password.
            ActivityLog::create(['user_id' => null, 'action' => 'auth.login_failed',
                'properties' => ['phone' => mb_substr(Phone::normalize($data['phone']), 0, 30), 'area' => 'admin'], 'ip_address' => $request->ip()]);

            DeviceAlerts::failedAttempt($request, $data['phone'], 'admin');

            return $fail();
        }

        if (! $user->isStaff()) {
            return $fail();
        }

        if ($user->locked_at !== null) {
            return $fail();
        }

        $request->session()->forget([self::PENDING, AdminSession::KEY]);
        if (! $user->hasVerifiedEmail()) {
            return back()->withErrors(['phone' => __('admin.msg_2fa_no_email')])->onlyInput('name', 'phone');
        }
        if (! EmailCodes::send($user->email, EmailCodes::LOGIN, $user->id)) {
            return back()->withErrors(['phone' => __('messages.em_delivery_failed')])->onlyInput('name', 'phone');
        }

        $request->session()->regenerate(true);
        $request->session()->put(self::PENDING, [
            'id' => $user->id, 'at' => now()->timestamp, 'binding' => AdminSession::binding($user),
        ]);

        return redirect()->route('admin.login.verify');
    }

    public function showVerify(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('admin.login');
        }

        return view('admin.login-verify', ['email' => $this->maskEmail($user->email)]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);

        [$user, $accepted] = DB::transaction(function () use ($request, $data) {
            $user = $this->pendingUser($request, lock: true);
            if (! $user) {
                return [null, false];
            }
            $accepted = EmailCodes::check($user->email, EmailCodes::LOGIN, $data['code'], $user->id);

            return [$user, $accepted];
        });
        if (! $user) {
            return redirect()->route('admin.login')->withErrors(['phone' => __('admin.msg_2fa_expired')]);
        }
        if (! $accepted) {
            ActivityLog::create(['user_id' => $user->id, 'action' => 'auth.admin_code_failed', 'properties' => null, 'ip_address' => $request->ip()]);

            return back()->withErrors(['code' => __('admin.msg_2fa_bad_code')]);
        }

        $request->session()->forget(self::PENDING);

        return $this->completeLogin($request, $user);
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('admin.login');
        }

        if (! EmailCodes::send($user->email, EmailCodes::LOGIN, $user->id)) {
            return back()->withErrors(['code' => __('messages.em_delivery_failed')]);
        }

        return back()->with('success', __(EmailCodes::transport(EmailCodes::LOGIN) === 'local_log' ? 'messages.em_local_delivery' : 'admin.msg_2fa_resent'));
    }

    private const PENDING = 'admin_2fa_pending';

    /** The account waiting for its emailed code (the session entry is only valid for 10 minutes). */
    private function pendingUser(Request $request, bool $lock = false): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || (now()->timestamp - (int) ($pending['at'] ?? 0)) > 600) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        $user = User::whereKey($pending['id'])->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return ($user && $user->isStaff() && $user->locked_at === null && $user->hasVerifiedEmail()
            && EmailCodes::transport(EmailCodes::LOGIN) !== null
            && ($pending['binding'] ?? null) === AdminSession::binding($user)) ? $user : null;
    }

    private function maskEmail(?string $email): string
    {
        $email ??= '';
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2) . str_repeat('*', max(1, mb_strlen($local) - 2)) . '@' . $domain;
    }

    private function completeLogin(Request $request, User $user): RedirectResponse
    {
        Auth::login($user, false);
        $request->session()->regenerate(true);
        $request->session()->put('auth_version', $user->session_version);
        $request->session()->put(AdminSession::KEY, [
            'binding' => AdminSession::binding($user), 'expires' => now()->addMinutes(30)->timestamp,
        ]);
        DeviceAlerts::handleLogin($request, $user);
        ActivityLog::record('auth.login');

        if ($user->hasRealVerifiedEmail()) {
            MailDelivery::send('resend', $user->email, new NoticeMail(
                __('mail.notice_admin_login_subject'),
                [__('mail.notice_admin_login_body', ['time' => now()->format('Y-m-d H:i'), 'ip' => $request->ip()])],
            ));
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        ActivityLog::record('auth.logout');
        $locale = $request->session()->get('locale');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($locale) {
            $request->session()->put('locale', $locale); // keep the chosen language after logging out
        }

        return redirect()->route('admin.login')->with('success', __('admin.msg_logged_out'));
    }
}
