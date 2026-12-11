<?php

namespace App\Support;

use App\Models\AppSetting;

/** Sender (From) used for every email. Set in the admin panel; falls back to the MAIL_FROM_* environment values. */
class MailSettings
{
    public static function fromAddress(): string
    {
        return AppSetting::get('mail_from_address') ?? (string) config('mail.from.address');
    }

    public static function fromName(): string
    {
        return AppSetting::get('mail_from_name') ?? (string) config('mail.from.name');
    }
}
