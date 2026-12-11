<?php

namespace Tests\Feature;

use App\Mail\NewDeviceMail;
use App\Models\User;
use App\Support\EmailCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LoginDeviceAlertTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
    private const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private function owner(): User
    {
        config(['mail.mailers.resend.password' => 'test-key']);

        return User::factory()->create([
            'name' => 'Owner Test', 'email' => 'owner@example.com', 'email_verified_at' => now(), 'phone' => '01066660001',
        ]);
    }

    private function signIn(string $ua)
    {
        return $this->withHeaders(['User-Agent' => $ua])
            ->post(route('login.store'), ['name' => 'Owner Test', 'phone' => '01066660001', 'password' => 'password-for-tests']);
    }

    private function lockUrl(User $user): string
    {
        return URL::temporarySignedRoute('account.lock', now()->addDay(), ['user' => $user->id, 'v' => $user->session_version]);
    }

    public function test_first_device_is_silent_and_a_new_device_sends_the_alert(): void
    {
        Mail::fake();
        $this->owner();

        $this->signIn(self::DESKTOP_UA)->assertRedirect();
        Mail::assertNotSent(NewDeviceMail::class);
        $this->post(route('logout'));

        $this->signIn(self::PHONE_UA)->assertRedirect();
        Mail::assertSent(NewDeviceMail::class, 1);
    }

    public function test_the_lock_link_locks_the_account_only_after_the_post(): void
    {
        $user = $this->owner();
        $url = $this->lockUrl($user);

        $this->get($url)->assertOk();
        $this->assertNull($user->fresh()->locked_at);

        $this->post($url)->assertOk();
        $this->assertNotNull($user->fresh()->locked_at);
        $this->assertSame(1, $user->fresh()->session_version);
    }

    public function test_a_used_lock_link_cannot_be_used_again(): void
    {
        $user = $this->owner();
        $url = $this->lockUrl($user);
        $this->post($url)->assertOk();

        $this->post($url)->assertForbidden();
    }

    public function test_a_link_without_a_valid_signature_is_refused(): void
    {
        $user = $this->owner();

        $this->get(route('account.lock', ['user' => $user->id, 'v' => 0]))->assertForbidden();
    }

    public function test_a_locked_account_cannot_sign_in(): void
    {
        $user = $this->owner();
        $this->post($this->lockUrl($user));

        $this->signIn(self::DESKTOP_UA)->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_locking_ends_an_existing_session(): void
    {
        $user = $this->owner();
        $this->signIn(self::DESKTOP_UA)->assertRedirect();
        $this->assertAuthenticated();

        $this->post($this->lockUrl($user))->assertOk();

        auth()->forgetUser(); // emulate a fresh request loading the changed account
        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_password_reset_unlocks_the_account(): void
    {
        Mail::fake();
        $user = $this->owner();
        $this->post($this->lockUrl($user));

        $code = EmailCodes::issue('owner@example.com', EmailCodes::RESET, $user->id);
        $this->post(route('password.update.store'), [
            'email' => 'owner@example.com', 'code' => $code,
            'password' => 'NewPassw0rd123', 'password_confirmation' => 'NewPassw0rd123',
        ])->assertRedirect(route('login'));

        $this->assertNull($user->fresh()->locked_at);
        $this->withHeaders(['User-Agent' => self::DESKTOP_UA])->post(route('login.store'), [
            'name' => $user->name, 'phone' => $user->phone, 'password' => 'NewPassw0rd123',
        ])->assertRedirect();
        $this->assertAuthenticated();
    }
}
