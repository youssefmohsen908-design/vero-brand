<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\ActivityLog;
use App\Models\EmailCode;
use App\Support\MailDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\PasswordRules;
use Illuminate\View\View;

class AdminAccountController extends Controller
{
    public function edit(): View
    {
        return view('admin.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRules::make()],
        ], [
            'current_password.current_password' => __('admin.msg_pw_wrong'),
            'password.confirmed' => __('admin.msg_pw_confirmed'),
            'password.different' => __('admin.msg_pw_different'),
            'password.min' => __('admin.msg_pw_min'),
            'password.letters' => __('admin.msg_pw_letters'),
            'password.numbers' => __('admin.msg_pw_numbers'),
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $user = $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => __('admin.msg_pw_wrong')]);
            }
            $user->forceFill([
                'password' => $data['password'], 'session_version' => $user->session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();
            EmailCode::where('user_id', $user->id)->whereNull('used_at')->delete();
            ActivityLog::record('auth.password_changed', $user);

            return $user;
        });
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user->email !== null) {
            MailDelivery::send('resend', $user->email, new NoticeMail(
                __('mail.notice_password_changed_subject'),
                [__('mail.notice_password_changed_body')],
            ));
        }

        return redirect()->route('admin.login')->with('success', __('admin.msg_pw_changed'));
    }
}
