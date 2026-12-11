<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class AdminSession
{
    public const KEY = 'admin_verified';

    public static function binding(User $user): array
    {
        return [
            'id' => $user->getAuthIdentifier(),
            'version' => (int) $user->session_version,
            'credential' => hash('sha256', $user->getAuthPassword()),
            'email' => $user->email,
            'role' => $user->role,
            'transport' => EmailCodes::transport(EmailCodes::LOGIN),
        ];
    }

    public static function valid(Request $request): bool
    {
        $user = $request->user();
        $proof = $request->session()->get(self::KEY);

        return $user?->isStaff() && $user->locked_at === null && $user->hasVerifiedEmail()
            && EmailCodes::transport(EmailCodes::LOGIN) !== null
            && is_array($proof) && ($proof['expires'] ?? 0) > now()->timestamp
            && ($proof['binding'] ?? null) === self::binding($user);
    }
}
