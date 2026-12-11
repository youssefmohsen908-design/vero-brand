<?php

namespace Tests\Feature;

use App\Mail\OrderPaidMail;
use App\Models\ActivityLog;
use App\Models\GatewayEvent;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Card payments: callbacks are applied once, a wrong amount never marks an order paid, and the confirmation email goes out once. */
class PaymentIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function cardOrder(float $total = 100.0): Order
    {
        config(['mail.mailers.brevo.password' => 'test-key']); // mail is enabled in this test
        $user = User::factory()->create(['email' => 'buyer@example.com', 'email_verified_at' => now()]);

        return Order::create([
            'user_id' => $user->id, 'order_number' => 'VRO-TEST-' . Str::upper(Str::random(6)),
            'customer_name' => 'Buyer', 'phone' => '01000000000', 'address' => 'Cairo',
            'payment_method' => 'card', 'subtotal' => $total, 'delivery_fee' => 0, 'total' => $total,
            'status' => 'pending', 'payment_status' => 'pending_payment', 'idempotency_key' => (string) Str::uuid(),
            'paymob_order_id' => '900001', 'payment_attempts' => 1,
        ]);
    }

    private function gatewayResult(int $txId, float $amount, bool $success = true): array
    {
        return [
            'id' => $txId, 'order' => ['id' => 900001], 'success' => $success, 'pending' => false,
            'is_refunded' => false, 'is_voided' => false, 'amount_cents' => (int) round($amount * 100), 'currency' => 'EGP',
        ];
    }

    public function test_a_replayed_success_callback_is_applied_once_and_emails_once(): void
    {
        Mail::fake();
        $order = $this->cardOrder(100.0);
        $orders = app(OrderService::class);

        $orders->applyGatewayResult($this->gatewayResult(7001, 100.0));
        $orders->applyGatewayResult($this->gatewayResult(7001, 100.0));
        $orders->applyGatewayResult($this->gatewayResult(7001, 100.0));

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, GatewayEvent::where('event_key', '7001:success')->count());
        Mail::assertSent(OrderPaidMail::class, 1);
    }

    public function test_a_wrong_amount_never_marks_the_order_paid(): void
    {
        Mail::fake();
        $order = $this->cardOrder(100.0);

        app(OrderService::class)->applyGatewayResult($this->gatewayResult(7002, 1.0));

        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.amount_mismatch']);
        Mail::assertNotSent(OrderPaidMail::class);
    }

    public function test_a_declined_attempt_can_be_followed_by_a_successful_retry(): void
    {
        Mail::fake();
        $order = $this->cardOrder(100.0);
        $orders = app(OrderService::class);

        $orders->applyGatewayResult($this->gatewayResult(7003, 100.0, false));
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.declined']);

        $orders->applyGatewayResult($this->gatewayResult(7004, 100.0, true));
        $this->assertSame('paid', $order->fresh()->payment_status);
        Mail::assertSent(OrderPaidMail::class, 1);
    }
}
