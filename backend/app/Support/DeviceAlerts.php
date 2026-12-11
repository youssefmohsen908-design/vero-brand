<?php

namespace App\Support;

use App\Mail\NewDeviceMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use App\Mail\NoticeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * Remembers the devices an account signs in from. A sign-in from a device the account has not used before
 * emails the owner, with a signed link that locks the account and ends every session.
 */
class DeviceAlerts
{
    public static function handleLogin(Request $request, User $user): void
    {
        $hash = hash('sha256', strtolower(trim((string) $request->userAgent())));
        $device = UserDevice::where('user_id', $user->id)->where('device_hash', $hash)->first();

        if ($device) {
            $device->forceFill(['last_seen_at' => now(), 'ip' => $request->ip()])->save();

            return;
        }

        // The first device ever recorded for an account is the one it was created on: no alert for it.
        $isFirst = ! UserDevice::where('user_id', $user->id)->exists();

        $description = self::describe($request);
        UserDevice::create([
            'user_id' => $user->id, 'device_hash' => $hash, 'description' => $description,
            'ip' => $request->ip(), 'last_seen_at' => now(),
        ]);

        if ($isFirst || ! $user->hasRealVerifiedEmail()) {
            return;
        }

        ActivityLog::create(['user_id' => $user->id, 'action' => 'auth.new_device', 'subject_type' => 'User',
            'subject_id' => $user->id, 'properties' => ['device' => $description], 'ip_address' => $request->ip()]);

        // The link carries the current session version: once the account is locked, the same link stops working.
        $lockUrl = URL::temporarySignedRoute('account.lock', now()->addDay(), [
            'user' => $user->id, 'v' => $user->session_version,
        ]);

        MailDelivery::send('resend', $user->email, new NewDeviceMail(
            $lockUrl, $description, (string) $request->ip(), now()->format('Y-m-d H:i'),
        ));
    }

    /**
     * Wrong password for a real account: after 3 failed tries within 15 minutes the owner gets one email
     * (at most one per hour) with the device and IP of the attempt. Nothing is revealed to the person typing.
     */
    public static function failedAttempt(Request $request, string $phone, string $area = 'storefront'): void
    {
        try {
            $normalized = Phone::normalize($phone);
            $user = $normalized !== '' ? User::where('phone', $normalized)->whereNotNull('email')->first() : null;
            if (! $user?->hasRealVerifiedEmail()) {
                return;
            }

            $key = 'login-fail:' . $user->id;
            RateLimiter::hit($key, 900);
            if (RateLimiter::attempts($key) < 3 || ! Cache::add('login-fail-mail:' . $user->id, 1, 3600)) {
                return;
            }

            MailDelivery::send('resend', $user->email, new NoticeMail(
                __('mail.notice_failed_login_subject'),
                [__('mail.notice_failed_login_body', [
                    'time' => now()->format('Y-m-d H:i'), 'ip' => (string) $request->ip(), 'device' => self::describe($request),
                ])],
            ));
        } catch (\Throwable $e) {
            report($e); // an alert must never break the login form
        }
    }

    /** Short readable label, e.g. "Chrome · Windows" or "Safari · iOS". */
    public static function describe(Request $request): string
    {
        $ua = (string) $request->userAgent();

        $os = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown device',
        };

        // Order matters: Edge and Opera also contain "Chrome", and Chrome contains "Safari".
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'Browser',
        };

        return $browser . ' · ' . $os;
    }
}
