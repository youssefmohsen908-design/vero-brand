<?php

namespace App\Support;

/** One canonical form for phone numbers, so "010 0000-0000" and "01000000000" are the same account. */
class Phone
{
    /** Keeps digits (Arabic-Indic digits are converted) and one leading "+"; everything else is dropped. */
    public static function normalize(?string $value): string
    {
        $value = strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $plus = str_starts_with(trim($value), '+') ? '+' : '';

        return $plus . preg_replace('/\D+/', '', $value);
    }
}
