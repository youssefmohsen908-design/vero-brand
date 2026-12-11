<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private mixed $lastActingUserId = null;

    protected function actingAsVerifiedStaff(\App\Models\User $user): static
    {
        $user->forceFill(['email' => $user->email ?? "staff-{$user->id}@example.com", 'email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession([
            'auth_version' => $user->session_version,
            \App\Support\AdminSession::KEY => [
                'binding' => \App\Support\AdminSession::binding($user),
                'expires' => now()->addMinutes(30)->timestamp,
            ],
        ]);
    }

    /**
     * The app uses AuthenticateSession, which logs a user out when the password hash kept in the session
     * belongs to someone else. A real second person has their own browser session, so when a test switches
     * to a different user it starts from a clean session; the same user keeps theirs (cart, etc.).
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $id = $user->getAuthIdentifier();
        if ($this->lastActingUserId !== null && $this->lastActingUserId != $id) {
            $this->flushSession();
        }
        $this->lastActingUserId = $id;
        $this->withSession(['auth_version' => $user->session_version ?? 0]);

        return parent::actingAs($user, $guard);
    }
}
