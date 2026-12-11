<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Login by name + phone number + password.
 * The phone number finds the account (it is unique); the name and the password must both match.
 * A wrong name, wrong phone and wrong password all cost the same time and give the same answer.
 */
class PhoneLogin
{
    public static function resolve(string $name, string $phone, string $password): ?User
    {
        static $dummy = null;

        $normalized = Phone::normalize($phone);
        $user = $normalized !== '' ? User::where('phone', $normalized)->first() : null;

        $passwordOk = Hash::check($password, $user?->password ?? ($dummy ??= Hash::make('timing-equalizer')));
        $nameOk = $user !== null && hash_equals(self::name($user->name), self::name($name));

        return ($user !== null && $passwordOk && $nameOk) ? $user : null;
    }

    /** Case-insensitive, whitespace-insensitive name comparison. */
    public static function name(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
