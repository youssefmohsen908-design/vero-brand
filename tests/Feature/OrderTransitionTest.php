<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTransitionTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $override = []): Order
    {
        $customer = User::factory()->create();

        return Order::create(array_merge([
            'user_id' => $customer->id, 'order_number' => 'RCH-T-' . random_int(100000, 999999),
            'customer_name' => 'T', 'phone' => '0100000000', 'address' => 'Addr',
            'payment_method' => 'cod', 'subtotal' => 10, 'total' => 10,
            'status' => 'pending', 'payment_status' => 'awaiting_review',
        ], $override));
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function patchOrder(User $by, Order $order, array $data)
    {
        return ($by->isStaff() ? $this->actingAsVerifiedStaff($by) : $this->actingAs($by))->from(route('admin.dashboard'))
            ->patch(route('admin.orders.status', $order), $data);
    }

    public function test_valid_transition_is_saved_with_history_and_activity_log(): void
    {
        $admin = $this->user('admin');
        $order = $this->order();

        $this->patchOrder($admin, $order, ['status' => 'accepted'])->assertSessionHasNoErrors();

        $this->assertSame('accepted', $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id, 'type' => 'status', 'from_value' => 'pending', 'to_value' => 'accepted', 'user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.updated', 'subject_id' => $order->id, 'user_id' => $admin->id]);
    }

    public function test_skipping_a_step_is_rejected(): void
    {
        $order = $this->order();

        $this->patchOrder($this->user('admin'), $order, ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_finished_orders_cannot_be_reopened(): void
    {
        $order = $this->order(['status' => 'cancelled']);

        $this->patchOrder($this->user('admin'), $order, ['status' => 'pending'])->assertSessionHasErrors('status');
    }

    public function test_transfer_order_without_receipt_cannot_be_marked_paid(): void
    {
        $order = $this->order(['payment_method' => 'iban', 'receipt_path' => null]);

        $this->patchOrder($this->user('admin'), $order, ['payment_status' => 'paid'])->assertSessionHasErrors('payment_status');
        $this->assertSame('awaiting_review', $order->fresh()->payment_status);
    }

    public function test_transfer_order_with_receipt_can_be_marked_paid(): void
    {
        $order = $this->order(['payment_method' => 'iban', 'receipt_path' => 'receipts/x.png']);

        $this->patchOrder($this->user('manager'), $order, ['payment_status' => 'paid'])->assertSessionHasNoErrors();
        $fresh = $order->fresh();
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertNotNull($fresh->paid_at);
    }

    public function test_cash_order_can_only_be_paid_once_ready(): void
    {
        $admin = $this->user('admin');
        $order = $this->order(['payment_method' => 'cod', 'status' => 'accepted']);
        $this->patchOrder($admin, $order, ['payment_status' => 'paid'])->assertSessionHasErrors('payment_status');

        $order->update(['status' => 'ready']);
        $this->patchOrder($admin, $order, ['payment_status' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_paid_status_is_locked(): void
    {
        $order = $this->order(['payment_method' => 'cod', 'status' => 'ready', 'payment_status' => 'paid']);

        $this->patchOrder($this->user('admin'), $order, ['payment_status' => 'rejected'])->assertSessionHasErrors('payment_status');
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_staff_can_update_status_but_cannot_verify_payment(): void
    {
        $staff = $this->user('staff');
        $order = $this->order(['payment_method' => 'iban', 'receipt_path' => 'receipts/x.png']);

        $this->patchOrder($staff, $order, ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->patchOrder($staff, $order, ['payment_status' => 'paid'])->assertForbidden();
        $this->assertSame('awaiting_review', $order->fresh()->payment_status);
    }

    public function test_customer_cannot_update_orders(): void
    {
        $order = $this->order();

        $this->patchOrder($this->user('customer'), $order, ['status' => 'accepted'])->assertForbidden();
    }

    public function test_cancelling_restores_stock_once(): void
    {
        $category = Category::create(['name' => 'Meals', 'slug' => 'meals']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Item', 'price' => 10, 'stock_quantity' => 5]);
        $order = $this->order();
        $order->items()->create(['product_id' => $product->id, 'product_name' => 'Item', 'unit_price' => 10, 'quantity' => 2]);
        $admin = $this->user('admin');

        $this->patchOrder($admin, $order, ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertTrue($order->fresh()->stock_restored);
    }

    public function test_only_permitted_roles_can_read_the_activity_log(): void
    {
        ActivityLog::create(['action' => 'test.action']);

        $this->actingAsVerifiedStaff($this->user('admin'))->get(route('admin.activity'))->assertOk()->assertSee('test.action');
        $this->actingAsVerifiedStaff($this->user('manager'))->get(route('admin.activity'))->assertOk();
        $this->actingAsVerifiedStaff($this->user('staff'))->get(route('admin.activity'))->assertForbidden();
        $this->actingAs($this->user('customer'))->get(route('admin.activity'))->assertForbidden();
    }
}
