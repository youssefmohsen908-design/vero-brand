<?php

namespace App\Http\Controllers;

use App\Mail\NoticeMail;
use App\Models\User;
use App\Models\EmailCode;
use App\Support\EmailCodes;
use App\Support\MailDelivery;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function requestForm(): View
    {
        return view('auth.forgot-password');
    }

    /** Always gives the same answer, so the form does not reveal which emails have an account. */
    public function sendCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']]);
        $email = Str::lower(trim($data['email']));

        if (EmailCodes::transport(EmailCodes::RESET) === null) {
            return back()->withErrors(['email' => __('messages.em_delivery_failed')]);
        }
        $user = User::where('email', $email)->whereNotNull('email_verified_at')->where('email_verified_locally', false)->first();
        if ($user) {
            // Do not expose whether a particular email has an account.
            EmailCodes::send($email, EmailCodes::RESET, $user->id);
        }

        $request->session()->put('reset_email', $email);

        return redirect()->route('password.reset.form')->with('success', __('messages.em_forgot_sent'));
    }

    public function resetForm(Request $request): View
    {
        return view('auth.reset-password', ['email' => $request->session()->get('reset_email')]);
    }

    /** A password reset always needs a code delivered to an already verified address. */
    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'confirmed', PasswordRules::make()],
        ]);

        $email = Str::lower(trim($data['email']));
        $valid = DB::transaction(function () use ($email, $data) {
            $user = User::where('email', $email)->whereNotNull('email_verified_at')->where('email_verified_locally', false)->lockForUpdate()->first();
            if (! $user || ! EmailCodes::check($email, EmailCodes::RESET, $data['code'], $user->id)) {
                return false;
            }
            $user->forceFill([
                'password' => $data['password'],
                'locked_at' => null,
                'remember_token' => Str::random(60),
                'session_version' => $user->session_version + 1,
            ])->save();
            EmailCode::where('user_id', $user->id)->whereNull('used_at')->delete();

            return true;
        });
        if (! $valid) {
            return back()->withErrors(['code' => __('messages.em_bad_code')])->withInput(['email' => $email]);
        }

        $request->session()->forget('reset_email');

        MailDelivery::send('resend', $email, new NoticeMail(
            __('mail.notice_password_changed_subject'),
            [__('mail.notice_password_changed_body')],
        ));

        return redirect()->route('login')->with('success', __('messages.em_reset_done'));
    }
}
