<?php

namespace App\Support;

use App\Mail\AccountCodeMail;
use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class EmailCodes
{
    public const VERIFY = 'verify_email';
    public const RESET = 'password_reset';
    public const LOGIN = 'admin_login';
    public const CHANGE = 'change_email';

    /** A configured key always wins. Log delivery is an explicit local-only opt-in. */
    public static function transport(string $purpose): ?string
    {
        if (filled(config('mail.mailers.resend.password'))) {
            return 'mail';
        }

        return app()->environment('local', 'testing')
            && config('vero.verification_delivery') === 'local_log'
            && in_array($purpose, [self::VERIFY, self::LOGIN], true) ? 'local_log' : null;
    }

    public static function send(string $email, string $purpose, int $userId): bool
    {
        $transport = self::transport($purpose);
        if ($transport === null) {
            return false;
        }

        $code = self::issue($email, $purpose, $userId);
        if ($transport === 'local_log') {
            Log::channel('verification')->info('LOCAL ONLY verification code', ['purpose' => $purpose, 'user_id' => $userId, 'code' => $code]);

            return true;
        }

        return MailDelivery::send('resend', $email, new AccountCodeMail($code, $purpose));
    }

    private static function storedPurpose(string $purpose): string
    {
        // A code issued to the local log cannot be used after switching to real mail.
        return self::transport($purpose) === 'local_log' ? 'local_' . $purpose : $purpose;
    }

    public static function issue(string $email, string $purpose, int $userId): string
    {
        $purpose = self::storedPurpose($purpose);

        return DB::transaction(function () use ($email, $purpose, $userId) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            EmailCode::where('user_id', $userId)->where('purpose', $purpose)->whereNull('used_at')->delete();
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            EmailCode::create([
                'user_id' => $userId,
                'email' => $email,
                'purpose' => $purpose,
                'code_hash' => Hash::make($code),
                'session_version' => (int) $user->session_version,
                'attempts' => 0,
                'expires_at' => now()->addMinutes((int) config('vero.email_code_minutes', 15)),
            ]);

            return $code;
        });
    }

    /** Call inside the account mutation transaction when consuming a code changes account data. */
    public static function check(string $email, string $purpose, string $code, int $userId): bool
    {
        // DEV ONLY shortcut: never active outside APP_ENV=local, so production and CI are unaffected.
        if (app()->environment('local') && config('vero.dev_any_code') && preg_match('/\A[0-9]{6}\z/', $code)) {
            return true;
        }

        if (self::transport($purpose) === null || ! preg_match('/\A[0-9]{6}\z/', $code)) {
            return false;
        }

        return DB::transaction(function () use ($email, $purpose, $code, $userId) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $row = EmailCode::where('user_id', $userId)->where('email', $email)
                ->where('session_version', $user->session_version)->where('purpose', self::storedPurpose($purpose))->whereNull('used_at')->latest('id')->lockForUpdate()->first();

            if (! $row || $row->expires_at->isPast() || $row->attempts >= (int) config('vero.email_code_max_attempts', 5)) {
                return false;
            }
            if (Hash::check($code, $row->code_hash)) {
                $row->forceFill(['used_at' => now()])->save();

                return true;
            }

            $row->increment('attempts');

            return false;
        });
    }
}
