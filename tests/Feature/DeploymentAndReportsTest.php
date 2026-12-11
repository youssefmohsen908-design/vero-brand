<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeploymentAndReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_unavailable_when_database_check_fails(): void
    {
        $this->get('/internal/ready')->assertOk()->assertSeeText('ready');
        DB::partialMock()->shouldReceive('select')->once()->with('SELECT 1')->andThrow(new \RuntimeException('internal details'));
        $this->get('/internal/ready')->assertServiceUnavailable()->assertSeeText('not ready')->assertDontSeeText('internal details');
    }

    public function test_collections_use_paid_date_without_unpaid_units_or_pretax_product_revenue(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $data = ['user_id' => $user->id, 'customer_name' => 'Test buyer', 'phone' => '01000000000', 'address' => 'Cairo',
            'payment_method' => 'cod', 'subtotal' => 150, 'delivery_fee' => 0, 'discount_amount' => 20, 'total' => 130, 'status' => 'pending'];
        $paid = Order::create($data + ['order_number' => 'VRO-OLD', 'payment_status' => 'paid', 'paid_at' => now()]);
        $paid->forceFill(['created_at' => now()->subDays(10)])->save();
        $paid->items()->create(['product_name' => 'Paid product', 'quantity' => 1, 'unit_price' => 150]);
        $unpaid = Order::create($data + ['order_number' => 'VRO-NEW', 'payment_status' => 'awaiting_review']);
        $unpaid->items()->create(['product_name' => 'Unpaid product', 'quantity' => 5, 'unit_price' => 30]);
        $period = ['from' => now()->toDateString(), 'to' => now()->toDateString()];
        $this->actingAsVerifiedStaff($user)->get(route('admin.reports.index', $period))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['orders'] === 1 && $summary['revenue'] === 130.0)
            ->assertSee('Paid product')->assertDontSee('Unpaid product');
        $csv = $this->get(route('admin.reports.export', $period))->assertOk()->streamedContent();
        $this->assertStringContainsString('discount_amount', $csv);
        $this->assertStringContainsString('paid_at', $csv);
        $this->assertStringContainsString('VRO-OLD', $csv);
        $this->assertStringContainsString('EGP,150.00,20.00', $csv);
    }
}
