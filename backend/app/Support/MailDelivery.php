<?php

namespace App\Support;

use App\Models\EmailLog;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one email through a named mailer ("resend" for account mails, "brevo" for order mails).
 * Every attempt is written to email_logs (sent / failed / skipped). A mail failure never breaks
 * the caller; callers must check the return value before saying verification mail was sent.
 */
class MailDelivery
{
    public static function send(string $mailer, string $to, Mailable $mail): bool
    {
        $label = class_basename($mail);

        // No API key / SMTP key yet: skip at once instead of waiting for a connection timeout.
        if (blank(config("mail.mailers.{$mailer}.password"))) {
            Log::warning("Email not sent: no credentials configured for the [{$mailer}] mailer.");
            self::log($mailer, $to, $label, 'skipped', null);

            return false;
        }

        try {
            Mail::mailer($mailer)->to($to)->send($mail);
            self::log($mailer, $to, $label, 'sent', null);

            return true;
        } catch (Throwable $e) {
            // SMTP errors can include message content or credentials. Persist only a safe diagnostic.
            Log::warning('Email delivery failed', ['mailer' => $mailer, 'error_type' => $e::class]);
            self::log($mailer, $to, $label, 'failed', $e::class);

            return false;
        }
    }

    private static function log(string $mailer, string $to, string $mailable, string $status, ?string $error): void
    {
        try {
            EmailLog::create([
                'mailer' => $mailer, 'recipient' => Str::limit($to, 190, ''), 'mailable' => $mailable,
                'status' => $status, 'error' => $error, 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e); // the log itself must never break a request
        }
    }
}
