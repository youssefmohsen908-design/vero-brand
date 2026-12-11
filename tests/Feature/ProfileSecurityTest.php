<?php

namespace Tests\Feature;

use App\Mail\AccountCodeMail;
use App\Mail\NoticeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_email_only_changes_after_password_and_verified_code(): void
    {
        Mail::fake();
        config(['mail.mailers.resend.password' => 'test-key']);
        $user = User::factory()->create(['email' => 'old@example.com', 'email_verified_at' => now()]);
        $data = ['name' => $user->name, 'phone' => $user->phone, 'email' => 'New@example.com'];
        $this->actingAs($user)->patch(route('profile.update'), $data)->assertSessionHasErrors('current_password');

        $this->patch(route('profile.update'), $data + ['current_password' => 'password-for-tests'])->assertSessionHasNoErrors();
        $this->assertSame('old@example.com', $user->fresh()->email);
        $mail = Mail::sent(AccountCodeMail::class)->sole();
        $this->assertTrue($mail->hasTo('new@example.com'));
        $wrong = $mail->code === '000000' ? '123456' : '000000';
        $this->post(route('profile.email.verify'), ['code' => $wrong, 'current_password' => 'password-for-tests'])->assertSessionHasErrors('code');
        $this->assertSame('old@example.com', $user->fresh()->email);

        $this->post(route('profile.email.verify'), ['code' => $mail->code, 'current_password' => 'password-for-tests'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);
        $this->assertSame(1, (int) $user->fresh()->session_version);
        Mail::assertSent(NoticeMail::class, fn ($notice) => $notice->hasTo('old@example.com'));
        $this->post(route('profile.email.verify'), ['code' => $mail->code, 'current_password' => 'password-for-tests'])->assertSessionHasErrors('code');
    }

    public function test_profile_cannot_remove_phone_or_use_another_accounts_normalized_number(): void
    {
        User::factory()->create(['phone' => '01012345678']);
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['', '010 1234-5678'] as $phone) {
            $this->patch(route('profile.update'), ['name' => $user->name, 'phone' => $phone, 'current_password' => 'password-for-tests'])
                ->assertSessionHasErrors('phone');
        }
        $this->assertSame($user->phone, $user->fresh()->phone);
    }
}
