<?php

namespace Tests\Feature;

use App\Mail\OrderPaidMail;
use App\Models\GatewayEvent;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class StripeCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'stripe.secret_key' => 'sk_test_x', 'stripe.webhook_secret' => self::SECRET,
            'stripe.enabled' => true, 'stripe.currency' => 'egp',
            'mail.mailers.brevo.password' => 'test-key',
        ]);
    }

    private function stripeOrder(float $total = 150.0, ?User $user = null): Order
    {
        $user ??= User::factory()->create(['email' => 'buyer@example.com', 'email_verified_at' => now()]);

        return Order::create([
            'user_id' => $user->id, 'order_number' => 'VRO-TEST-' . Str::upper(Str::random(6)),
            'customer_name' => 'Buyer', 'phone' => '01000000000', 'address' => 'Cairo',
            'payment_method' => 'stripe', 'subtotal' => $total, 'delivery_fee' => 0, 'total' => $total,
            'status' => 'pending', 'payment_status' => 'pending_payment', 'idempotency_key' => (string) Str::uuid(),
            'payment_attempts' => 0,
        ]);
    }

    private function signedWebhook(array $event, ?int $timestamp = null, ?string $secret = null): array
    {
        $payload = json_encode($event);
        $t = $timestamp ?? time();
        $sig = hash_hmac('sha256', $t . '.' . $payload, $secret ?? self::SECRET);

        return [$payload, "t={$t},v1={$sig}"];
    }

    private function sendWebhook(string $payload, string $header)
    {
        return $this->call('POST', '/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $header,
        ], $payload);
    }

    private function completedEvent(Order $order, string $sessionId, int $amountCents, string $currency = 'egp'): array
    {
        return ['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => $sessionId, 'payment_status' => 'paid', 'amount_total' => $amountCents, 'currency' => $currency,
            'payment_intent' => 'pi_test_1', 'client_reference_id' => (string) $order->id,
        ]]];
    }

    public function test_pay_button_creates_a_checkout_session_and_redirects_to_stripe(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response([
            'id' => 'cs_test_9', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_9', 'status' => 'open',
        ])]);
        $user = User::factory()->create(['email' => 'buyer@example.com', 'email_verified_at' => now()]);
        $order = $this->stripeOrder(150.0, $user);

        $this->actingAs($user)->post(route('orders.stripe.pay', $order))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_9');

        $this->assertSame('cs_test_9', $order->fresh()->stripe_session_id);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'checkout/sessions')
            && str_contains($request->body(), 'unit_amount%5D=15000'));
    }

    public function test_an_invalid_signature_is_rejected(): void
    {
        $order = $this->stripeOrder();
        [$payload] = $this->signedWebhook($this->completedEvent($order, 'cs_test_1', 15000));

        $this->sendWebhook($payload, 't=' . time() . ',v1=forged')->assertStatus(400);
        $this->assertSame('pending_payment', $order->fresh()->payment_status);
    }

    public function test_an_old_signature_is_rejected(): void
    {
        $order = $this->stripeOrder();
        [$payload, $header] = $this->signedWebhook($this->completedEvent($order, 'cs_test_1', 15000), time() - 3600);

        $this->sendWebhook($payload, $header)->assertStatus(400);
    }

    public function test_a_signed_success_marks_the_order_paid_once_and_emails_once(): void
    {
        Mail::fake();
        $order = $this->stripeOrder(150.0);
        $order->forceFill(['stripe_session_id' => 'cs_test_2'])->save();

        [$payload, $header] = $this->signedWebhook($this->completedEvent($order, 'cs_test_2', 15000));
        $this->sendWebhook($payload, $header)->assertOk();
        $this->sendWebhook($payload, $header)->assertOk();
        $this->sendWebhook($payload, $header)->assertOk();

        $fresh = $order->fresh();
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertSame('pi_test_1', $fresh->stripe_payment_intent);
        $this->assertSame(1, GatewayEvent::where('event_key', 'stripe:cs_test_2:paid')->count());
        Mail::assertSent(OrderPaidMail::class, 1);
    }

    public function test_a_wrong_amount_never_marks_the_order_paid(): void
    {
        Mail::fake();
        $order = $this->stripeOrder(150.0);
        $order->forceFill(['stripe_session_id' => 'cs_test_3'])->save();

        [$payload, $header] = $this->signedWebhook($this->completedEvent($order, 'cs_test_3', 100));
        $this->sendWebhook($payload, $header)->assertOk();

        $this->assertSame('failed', $order->fresh()->payment_status);
        Mail::assertNotSent(OrderPaidMail::class);
    }

    public function test_an_unpaid_async_event_does_not_mark_the_order_paid(): void
    {
        $order = $this->stripeOrder(150.0);
        $order->forceFill(['stripe_session_id' => 'cs_test_4'])->save();
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_4', 'payment_status' => 'unpaid', 'amount_total' => 15000, 'currency' => 'egp',
            'client_reference_id' => (string) $order->id,
        ]]];

        [$payload, $header] = $this->signedWebhook($event);
        $this->sendWebhook($payload, $header)->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->payment_status);
    }
    public function test_complete_session_awaiting_confirmation_does_not_start_another_session(): void
    {
        $order = $this->stripeOrder();
        $order->update(['stripe_session_id' => 'cs_complete', 'payment_attempts' => 1]);
        Http::preventStrayRequests();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_complete', 'status' => 'complete', 'payment_status' => 'paid'])]);
        $this->actingAs($order->user)->post(route('orders.stripe.pay', $order))->assertRedirect(route('orders.show', $order));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET');
        $this->assertSame('cs_complete', $order->fresh()->stripe_session_id);
    }

    public function test_uncertain_session_creation_reuses_the_same_idempotency_key(): void
    {
        $order = $this->stripeOrder();
        Http::preventStrayRequests();
        Http::fake(['api.stripe.com/*' => Http::sequence()->push([], 500)->push([
            'id' => 'cs_retry', 'url' => 'https://checkout.stripe.com/example', 'status' => 'open',
        ])]);
        $this->actingAs($order->user)->post(route('orders.stripe.pay', $order))->assertSessionHasErrors('payment');
        $this->assertNotNull($order->fresh()->gateway_started_at);
        $this->post(route('orders.stripe.pay', $order))->assertRedirect('https://checkout.stripe.com/example');
        $sent = Http::recorded();
        $this->assertCount(2, $sent);
        $this->assertSame($sent[0][0]->header('Idempotency-Key'), $sent[1][0]->header('Idempotency-Key'));
        $this->assertSame($sent[0][0]->data(), $sent[1][0]->data());
        $this->assertSame(1, $order->fresh()->payment_attempts);
    }

    public function test_cancelled_stripe_order_needs_reconciliation_and_fires_no_paid_mail(): void
    {
        Mail::fake();
        $order = $this->stripeOrder();
        $order->update(['stripe_session_id' => 'cs_late', 'status' => 'cancelled', 'stock_restored' => true]);
        [$payload, $header] = $this->signedWebhook($this->completedEvent($order, 'cs_late', 15000));
        $this->sendWebhook($payload, $header)->assertOk();
        $this->sendWebhook($payload, $header)->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('payment_review', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->paid_at);
        $this->assertDatabaseCount('activity_logs', 1);
        Mail::assertNotSent(OrderPaidMail::class);
    }

    public function test_stripe_refunds_can_arrive_before_confirmation_and_never_go_backwards(): void
    {
        Mail::fake();
        $order = $this->stripeOrder();
        $order->update(['stripe_session_id' => 'cs_refund']);
        $refund = fn ($amount) => ['type' => 'charge.refunded', 'data' => ['object' => [
            'payment_intent' => 'pi_test_1', 'amount' => 15000, 'amount_refunded' => $amount, 'currency' => 'egp',
        ]]];
        $this->sendWebhook(...$this->signedWebhook($refund(4000)))->assertOk();
        $this->sendWebhook(...$this->signedWebhook($this->completedEvent($order, 'cs_refund', 15000)))->assertOk();
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->sendWebhook(...$this->signedWebhook($refund(15000)))->assertOk();
        $this->sendWebhook(...$this->signedWebhook($refund(6000)))->assertOk();
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(15000, $order->fresh()->refunded_cents);
        $this->assertEquals(15000, \Illuminate\Support\Facades\DB::table('stripe_refund_entries')->sum('delta_cents'));
        Mail::assertNotSent(OrderPaidMail::class);
    }

    public function test_stripe_does_not_release_stock_until_expired_and_unpaid(): void
    {
        $order = $this->stripeOrder();
        $order->forceFill(['stripe_session_id' => 'cs_stale', 'created_at' => now()->subHours(2)])->save();
        Http::preventStrayRequests();
        Http::fake(['api.stripe.com/*' => Http::sequence()
            ->push(['status' => 'complete', 'payment_status' => 'paid'])
            ->push(['status' => 'open', 'payment_status' => 'unpaid'])
            ->push(['status' => 'expired', 'payment_status' => 'unpaid'])]);
        $service = app(\App\Services\OrderService::class);
        $this->assertSame(0, $service->cancelUnpaidCardOrders());
        $this->assertFalse($order->fresh()->stock_restored);
        $this->assertSame(1, $service->cancelUnpaidCardOrders());
        $this->assertTrue($order->fresh()->stock_restored);
    }
}
