<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Requests\RegisterRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AdminSession;
use App\Support\EmailCodes;
use App\Support\Phone;
use App\Support\DeviceAlerts;
use App\Support\PhoneLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('auth.login');
    }

    public function login(Request $r)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $user = PhoneLogin::resolve($data['name'], $data['phone'], $data['password']);

        if (! $user) {
            ActivityLog::create(['user_id' => null, 'action' => 'auth.login_failed',
                'properties' => ['phone' => mb_substr(Phone::normalize($data['phone']), 0, 30), 'area' => 'storefront'], 'ip_address' => $r->ip()]);

            DeviceAlerts::failedAttempt($r, $data['phone'], 'storefront');

            return back()->withErrors(['phone' => __('messages.invalid_credentials')])->onlyInput('name', 'phone');
        }

        if ($user->locked_at !== null) {
            return back()->withErrors(['phone' => __('messages.em_locked_login')])->onlyInput('name', 'phone');
        }

        if ($user->email !== null && ! $user->hasVerifiedEmail()) {
            $sent = EmailVerificationController::start($r, $user);

            return $sent ? redirect()->route('verify.show')
                : redirect()->route('verify.show')->withErrors(['code' => __('messages.em_delivery_failed')]);
        }

        $r->session()->forget([AdminSession::KEY, 'admin_2fa_pending']);
        Auth::login($user, $r->boolean('remember'));
        $r->session()->regenerate();
        $r->session()->put('auth_version', $user->session_version);
        DeviceAlerts::handleLogin($r, $user);

        if ($user->isStaff()) {
            ActivityLog::record('auth.login');
        }

        return redirect()->intended(route('home'));
    }

    public function registerForm()
    {
        return view('auth.register');
    }

    public function register(RegisterRequest $r)
    {
        if (EmailCodes::transport(EmailCodes::VERIFY) === null) {
            return back()->withErrors(['email' => __('messages.em_delivery_failed')])->withInput($r->except('password', 'password_confirmation'));
        }

        $user = User::create($r->safe()->except('password_confirmation'));

        // Not signed in yet: the account is activated by the emailed code first.
        $sent = EmailVerificationController::start($r, $user);

        return $sent ? redirect()->route('verify.show')
            : redirect()->route('verify.show')->withErrors(['code' => __('messages.em_delivery_failed')]);
    }

    public function logout(Request $r)
    {
        $locale = $r->session()->get('locale');
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        if ($locale) {
            $r->session()->put('locale', $locale); // keep the chosen language after logging out
        }

        return redirect()->route('home');
    }
}
