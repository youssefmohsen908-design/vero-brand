<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(?string $receiptPath = null): Order
    {
        $customer = User::factory()->create();
        return Order::create([
            'user_id' => $customer->id,
            'order_number' => 'RCH-TEST-000001',
            'customer_name' => 'Test',
            'phone' => '0100000000',
            'address' => 'Test address',
            'payment_method' => 'iban',
            'total' => 10,
            'status' => 'pending',
            'payment_status' => 'awaiting_review',
            'receipt_path' => $receiptPath,
        ]);
    }

    public function test_guest_cannot_view_receipt(): void
    {
        $order = $this->makeOrder();
        $this->get(route('admin.orders.receipt', $order))->assertRedirect(route('admin.login'));
    }

    public function test_non_admin_cannot_view_receipt(): void
    {
        $order = $this->makeOrder();
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(route('admin.orders.receipt', $order))
            ->assertForbidden();
    }

    public function test_admin_gets_404_when_order_has_no_receipt(): void
    {
        $order = $this->makeOrder(null);
        $this->actingAsVerifiedStaff(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.orders.receipt', $order))
            ->assertNotFound();
    }
}
