<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\PasswordRules;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Accounts have no email, so a forgotten password is reset by the store owner with this command. */
class SetUserPassword extends Command
{
    protected $signature = 'vero:set-password {phone}';

    protected $description = 'Set a new password for an account (used when a customer or staff member forgot theirs)';

    public function handle(): int
    {
        $user = User::where('phone', Phone::normalize($this->argument('phone')))->first();
        if (! $user) {
            $this->error('No account with that phone number.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password');
        $check = Validator::make(['password' => $password], ['password' => ['required', PasswordRules::make()]]);
        if ($check->fails()) {
            $this->error($check->errors()->first('password'));

            return self::FAILURE;
        }

        // The model cast hashes it; a new remember token ends "remember me" sessions on other devices.
        $user->forceFill(['password' => $password, 'session_version' => $user->session_version + 1, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
        ActivityLog::record('auth.password_reset_by_owner', $user);
        $this->info("Password updated for {$user->name} ({$user->phone}).");

        return self::SUCCESS;
    }
}
