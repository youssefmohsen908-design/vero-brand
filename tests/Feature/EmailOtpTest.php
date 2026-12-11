<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EmailCodes;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailOtpTest extends TestCase
{
    use RefreshDatabase;

    private function unconfirmedUser(): User
    {
        return User::factory()->create([
            'name' => 'Layla Test', 'email' => 'otp@example.com', 'phone' => '01077770001', 'email_verified_at' => null,
        ]);
    }

    private function signInAttempt(): void
    {
        $this->post(route('login.store'), ['name' => 'Layla Test', 'phone' => '01077770001', 'password' => 'password-for-tests'])
            ->assertRedirect(route('verify.show'));
    }

    public function test_unconfirmed_account_cannot_sign_in_until_the_code_is_entered(): void
    {
        $this->unconfirmedUser();

        $this->signInAttempt();
        $this->assertGuest();
    }

    public function test_local_mode_requires_the_exact_code(): void
    {
        $user = $this->unconfirmedUser();

        $this->signInAttempt();
        $code = EmailCodes::issue('otp@example.com', EmailCodes::VERIFY, $user->id);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post(route('verify.store'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('verify.store'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_password_reset_uses_a_code_delivered_by_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['mail.mailers.resend.password' => 'test-key']);
        $user = $this->unconfirmedUser();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->post(route('password.email'), ['email' => 'otp@example.com'])->assertRedirect(route('password.reset.form'));
        $code = EmailCodes::issue('otp@example.com', EmailCodes::RESET, $user->id);
        $wrong = $code === '123456' ? '654321' : '123456';

        $this->post(route('password.update.store'), [
            'email' => 'otp@example.com', 'code' => $wrong,
            'password' => 'NewPassw0rd123', 'password_confirmation' => 'NewPassw0rd123',
        ])->assertSessionHasErrors('code');

        $this->post(route('password.update.store'), [
            'email' => 'otp@example.com', 'code' => $code,
            'password' => 'NewPassw0rd123', 'password_confirmation' => 'NewPassw0rd123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewPassw0rd123', $user->fresh()->password));
    }
}
