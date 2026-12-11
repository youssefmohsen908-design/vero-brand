<?php

namespace App\Http\Controllers;

use App\Mail\NoticeMail;
use App\Models\User;
use App\Models\EmailCode;
use App\Support\AdminSession;
use App\Support\EmailCodes;
use App\Support\MailDelivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(): View
    {
        return view('profile.show', ['user' => auth()->user()]);
    }

    public function update(UpdateProfileRequest $r): RedirectResponse
    {
        $data = $r->validated();
        try {
            [$user, $email, $identityChanged] = DB::transaction(function () use ($r, $data) {
                $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless($user->locked_at === null && (int) $user->session_version === (int) $r->session()->get('auth_version'), 403);
                $email = $data['email'] ?? $user->email;
                $emailChanged = $email !== $user->email;
                $identityChanged = $data['name'] !== $user->name || $data['phone'] !== $user->phone;
                if ($emailChanged || $identityChanged) {
                    abort_unless(! $user->isStaff(), 403);
                    $this->checkPassword($user, $data['current_password'] ?? '');
                }
                if ($emailChanged && EmailCodes::transport(EmailCodes::CHANGE) === null) {
                    throw ValidationException::withMessages(['email' => __('messages.em_delivery_failed')]);
                }
                $user->forceFill(['name' => $data['name'], 'phone' => $data['phone'], 'address' => $data['address'] ?? $user->address]);
                if ($identityChanged) {
                    $this->invalidateOtherSessions($user);
                }
                $user->save();

                return [$user, $emailChanged ? $email : null, $identityChanged];
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['phone' => __('messages.profile_duplicate')]);
        }
        if ($identityChanged) {
            $this->refreshSession($r, $user);
        }
        if ($email !== null) {
            $r->session()->forget('pending_profile_email');
            if (! EmailCodes::send($email, EmailCodes::CHANGE, $user->id)) {
                return back()->withErrors(['email' => __('messages.em_delivery_failed')]);
            }
            $r->session()->put('pending_profile_email', ['email' => $email, 'version' => (int) $user->session_version]);

            return back()->with('success', __('messages.profile_email_pending'));
        }

        return back()->with('success', __('messages.profile_saved'));
    }

    public function verifyEmail(Request $r): RedirectResponse
    {
        $data = $r->validate(['code' => ['required', 'string', 'size:6'], 'current_password' => ['required', 'string', 'max:200']]);
        $pending = $r->session()->get('pending_profile_email');
        if (! is_array($pending)) {
            return back()->withErrors(['code' => __('messages.em_pending_session')]);
        }

        try {
            [$user, $oldEmail] = DB::transaction(function () use ($r, $pending, $data) {
                $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(! $user->isStaff() && $user->locked_at === null, 403);
                $this->checkPassword($user, $data['current_password']);
                if ($pending['version'] !== (int) $user->session_version
                    || ! EmailCodes::check($pending['email'], EmailCodes::CHANGE, $data['code'], $user->id)) {
                    return [null, null];
                }
                $old = $user->hasRealVerifiedEmail() ? $user->email : null;
                $user->forceFill(['email' => $pending['email'], 'email_verified_at' => now(), 'email_verified_locally' => false]);
                $this->invalidateOtherSessions($user);
                $user->save();

                return [$user, $old];
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['email' => __('messages.profile_duplicate')]);
        }
        if (! $user) {
            return back()->withErrors(['code' => __('messages.em_bad_code')]);
        }

        $r->session()->forget('pending_profile_email');
        $this->refreshSession($r, $user);
        $sent = $oldEmail === null || MailDelivery::send('resend', $oldEmail, new NoticeMail(
            __('mail.notice_email_changed_subject'), [__('mail.notice_email_changed_body')],
        ));

        return $sent ? back()->with('success', __('messages.profile_saved'))
            : back()->withErrors(['email' => __('messages.profile_email_notice_failed')]);
    }

    private function checkPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('messages.confirm_password')]);
        }
    }

    private function invalidateOtherSessions(User $user): void
    {
        EmailCode::where('user_id', $user->id)->whereNull('used_at')->delete();
        $user->forceFill(['session_version' => $user->session_version + 1, 'remember_token' => Str::random(60)]);
    }

    private function refreshSession(Request $request, User $user): void
    {
        auth()->setUser($user);
        $request->session()->forget([AdminSession::KEY, 'admin_2fa_pending']);
        $request->session()->put('auth_version', $user->session_version);
        $request->session()->regenerate(true);
    }

    public function orders(): View
    {
        return view('profile.orders', ['orders' => auth()->user()->orders()->latest()->paginate(10)]);
    }

    public function destroy(Request $r): RedirectResponse
    {
        $r->validate(['password' => 'required|current_password']);
        $u = $r->user();

        if ($u->isStaff()) {
            return back()->withErrors(['password' => __('messages.staff_cannot_delete')]);
        }

        // Orders, items and payment history are financial records: the database sets
        // orders.user_id to NULL on delete (see migration 2026_02_01_000000), so they are kept.
        auth()->logout();
        $u->delete();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('home');
    }
}
