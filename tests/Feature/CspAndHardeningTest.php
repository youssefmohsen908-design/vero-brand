<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Written but not executed in the authoring environment (no PHP available). */
class CspAndHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_view_uses_inline_event_handlers_which_the_csp_blocks(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\son(click|change|submit|input|load|error|focus|blur)\s*=/i',
                $file->getContents(),
                "Inline event handler in {$file->getRelativePathname()} (blocked by CSP)"
            );
            $this->assertStringNotContainsString('javascript:', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_complaints_are_rate_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('complaints.store'), ['subject' => 's', 'message' => 'm']);
        }
        $this->actingAs($user)->post(route('complaints.store'), ['subject' => 's', 'message' => 'm'])
            ->assertStatus(429);
    }

    public function test_customer_cannot_open_admin_or_receipts(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer)->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.payments.edit'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.activity'))->assertForbidden();
    }

    public function test_staff_cannot_open_payment_settings_or_activity_log(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAsVerifiedStaff($staff)->get(route('admin.payments.edit'))->assertForbidden();
        $this->actingAsVerifiedStaff($staff)->get(route('admin.activity'))->assertForbidden();
    }

    public function test_failed_login_is_audited_without_the_password(): void
    {
        $this->post(route('login.store'), ['name' => 'Nobody', 'phone' => '01000000001', 'password' => 'SecretGuess123']);
        $row = \App\Models\ActivityLog::where('action', 'auth.login_failed')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('SecretGuess123', json_encode($row->properties));
    }
}
