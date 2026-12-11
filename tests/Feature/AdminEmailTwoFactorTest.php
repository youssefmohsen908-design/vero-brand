<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EmailCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEmailTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $extra = []): User
    {
        $admin = User::factory()->create($extra + ['name' => 'Vero Admin', 'phone' => '01012345678', 'email' => 'boss@example.com', 'email_verified_at' => now()]);
        $admin->forceFill(['role' => 'admin', 'is_admin' => true])->save();

        return $admin;
    }

    private function password(User $admin): void
    {
        $this->post(route('admin.login.store'), ['name' => $admin->name, 'phone' => $admin->phone, 'password' => 'password-for-tests'])
            ->assertRedirect(route('admin.login.verify'));
    }

    public function test_correct_password_alone_does_not_sign_a_staff_member_in(): void
    {
        $this->password($this->admin());

        $this->assertGuest();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_wrong_code_is_rejected_and_the_right_code_signs_in(): void
    {
        $admin = $this->admin();
        $this->password($admin);

        $code = EmailCodes::issue('boss@example.com', EmailCodes::LOGIN, $admin->id);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post(route('admin.login.verify.store'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('admin.login.verify.store'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_code_is_dead_after_too_many_wrong_attempts(): void
    {
        $admin = $this->admin();
        $this->password($admin);

        $code = EmailCodes::issue('boss@example.com', EmailCodes::LOGIN, $admin->id);
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.verify.store'), ['code' => $wrong]);
        }

        $this->post(route('admin.login.verify.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_staff_account_without_a_confirmed_email_cannot_sign_in(): void
    {
        $admin = $this->admin(['email' => null, 'email_verified_at' => null]);

        $this->post(route('admin.login.store'), ['name' => $admin->name, 'phone' => $admin->phone, 'password' => 'password-for-tests'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_verify_page_needs_a_password_step_first(): void
    {

        $this->get(route('admin.login.verify'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.verify.store'), ['code' => '123456'])->assertRedirect(route('admin.login'));
    }
    public function test_admin_proof_expires_and_is_revoked_with_account_version(): void
    {
        $admin = $this->admin();
        $this->actingAsVerifiedStaff($admin)->get(route('admin.dashboard'))->assertOk();
        $this->travel(31)->minutes();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->actingAsVerifiedStaff($admin)->get(route('admin.dashboard'))->assertOk();
        $admin->increment('session_version');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }
}
