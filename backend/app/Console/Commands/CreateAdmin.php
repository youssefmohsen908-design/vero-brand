<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\EmailCodes;
use App\Support\PasswordRules;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'vero:create-admin {phone : e.g. 01000000000} {--name=Vero Admin : the name used at login} {--email= : confirmed email that receives the sign-in code}';

    protected $description = 'Create or promote a Vero administrator account (login: name + phone + password)';

    public function handle(): int
    {
        $phone = Phone::normalize($this->argument('phone'));
        if (! preg_match('/^\+?[0-9]{8,15}$/', $phone)) {
            $this->error('Invalid phone number.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Admin password (minimum 12 characters)');
        $check = Validator::make(['password' => $password], ['password' => ['required', 'min:12', PasswordRules::make()]]);
        if ($check->fails()) {
            $this->error($check->errors()->first('password'));

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->option('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $this->error('A valid --email address is required for the sign-in code.');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['phone' => $phone]);
        if (User::where('email', $email)->when($user->exists, fn ($q) => $q->whereKeyNot($user->id))->exists()) {
            $this->error('That email is already assigned to another account.');

            return self::FAILURE;
        }
        $user->name = (string) $this->option('name');
        $user->password = Hash::make($password);
        $user->is_admin = true;
        $user->role = 'admin';
        $user->email = $email;
        $user->email_verified_at = now(); // explicitly assigned by the server operator
        $user->email_verified_locally = EmailCodes::transport(EmailCodes::LOGIN) === 'local_log';
        $user->session_version = (int) $user->session_version + 1;
        $user->remember_token = Str::random(60);
        $user->save();

        $this->info('Administrator account created/updated. Log in at /admin/login with this name, phone and password' . ', then enter the verification code for ' . $email . '.');

        return self::SUCCESS;
    }
}
