<?php

namespace Tests\Feature;

use App\Mail\AccountCodeMail;
use App\Models\User;
use App\Support\EmailCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class OtpSetupModeTest extends TestCase
{
    use RefreshDatabase;

    private function registration(): array
    {
        return ['name' => 'Buyer', 'phone' => '01088889999', 'email' => 'buyer@example.com', 'address' => 'Cairo',
            'password' => 'longenough-1', 'password_confirmation' => 'longenough-1'];
    }

    public function test_local_random_code_is_required_and_consumed(): void
    {
        config(['vero.verification_delivery' => 'local_log', 'mail.mailers.resend.password' => null]);
        $code = null;
        $log = Mockery::mock(\Psr\Log\LoggerInterface::class);
        $log->shouldReceive('info')->once()->with('LOCAL ONLY verification code', Mockery::on(function ($context) use (&$code) {
            $code = $context['code'];

            return preg_match('/\A[0-9]{6}\z/', $code) === 1;
        }));
        Log::shouldReceive('channel')->once()->with('verification')->andReturn($log);
        $this->post(route('register.store'), $this->registration())->assertRedirect(route('verify.show'));
        $user = User::where('email', 'buyer@example.com')->firstOrFail();
        $this->post(route('verify.store'), ['code' => $code === '123456' ? '654321' : '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('verify.store'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertFalse(EmailCodes::check($user->email, EmailCodes::VERIFY, $code, $user->id));
    }

    public function test_production_never_uses_local_log_without_mail(): void
    {
        $this->app->instance('env', 'production');
        config(['vero.verification_delivery' => 'local_log', 'mail.mailers.resend.password' => null]);
        $this->assertNull(EmailCodes::transport(EmailCodes::VERIFY));
        $this->assertNull(EmailCodes::transport(EmailCodes::LOGIN));
        $user = User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com', 'email_verified_at' => now()]);
        $this->withSession(['_token' => 'test-csrf'])->post(route('admin.login.store'), ['_token' => 'test-csrf', 'name' => $user->name, 'phone' => $user->phone, 'password' => 'password-for-tests'])
            ->assertSessionHasErrors(['phone' => __('messages.em_delivery_failed')]);
        $this->assertGuest();
        $this->assertDatabaseCount('email_codes', 0);
    }

    public function test_a_real_key_takes_precedence_and_invalidates_log_codes(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com']);
        config(['vero.verification_delivery' => 'local_log', 'mail.mailers.resend.password' => null]);
        $old = EmailCodes::issue($user->email, EmailCodes::VERIFY, $user->id);
        $this->assertNull(EmailCodes::transport(EmailCodes::RESET));
        Mail::fake();
        config(['mail.mailers.resend.password' => 'test-only']);
        $this->assertSame('mail', EmailCodes::transport(EmailCodes::VERIFY));
        $this->assertFalse(EmailCodes::check($user->email, EmailCodes::VERIFY, $old, $user->id));
        $this->assertTrue(EmailCodes::send($user->email, EmailCodes::VERIFY, $user->id));
        Mail::assertSent(AccountCodeMail::class);
    }
    public function test_a_local_verification_session_does_not_survive_switching_to_mail(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com', 'email_verified_at' => now(), 'email_verified_locally' => true]);
        $this->actingAs($user)->get(route('profile.show'))->assertOk();
        config(['mail.mailers.resend.password' => 'test-key']);
        $this->get(route('profile.show'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
