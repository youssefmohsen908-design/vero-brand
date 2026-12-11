<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymobCardPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'paymob.enabled' => true,
            'paymob.secret_key' => 'sk_test_x',
            'paymob.public_key' => 'pk_test_x',
            'paymob.hmac_secret' => 'hmac_test_secret',
            'paymob.integration_ids' => [123456],
        ]);
    }

    private function cardOrder(?int $stock = 10): array
    {
        $category = Category::firstOrCreate(['slug' => 'tops'], ['name' => 'Tops']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Shirt', 'price' => 125.50, 'is_available' => true, 'stock_quantity' => $stock]);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 2]]])
            ->post(route('orders.store'), [
                'name' => 'Customer', 'phone' => '01000000000', 'address' => 'Cairo, test street 1',
                'payment_method' => 'card', 'idempotency_key' => (string) Str::uuid(),
            ])->assertRedirect();

        return [Order::firstOrFail(), $user, $product];
    }

    private function callbackObj(Order $order, array $override = []): array
    {
        return array_replace_recursive([
            'id' => 987654321, 'pending' => false, 'amount_cents' => (int) round($order->total * 100), 'success' => true,
            'is_auth' => false, 'is_capture' => false, 'is_standalone_payment' => true, 'is_voided' => false, 'is_refunded' => false,
            'is_3d_secure' => true, 'integration_id' => 123456, 'has_parent_transaction' => false, 'owner' => 1,
            'created_at' => '2026-12-08T10:00:00.000000', 'currency' => 'EGP', 'error_occured' => false,
            'order' => ['id' => 555, 'merchant_order_id' => $order->order_number],
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        ], $override);
    }

    /** Independent re-implementation of Paymob's documented signature, so the service is checked against the spec. */
    private function sign(array $o): string
    {
        $b = fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        $s = $o['source_data'];
        $str = implode('', array_map($b, [
            $o['amount_cents'], $o['created_at'], $o['currency'], $o['error_occured'], $o['has_parent_transaction'], $o['id'],
            $o['integration_id'], $o['is_3d_secure'], $o['is_auth'], $o['is_capture'], $o['is_refunded'], $o['is_standalone_payment'],
            $o['is_voided'], $o['order']['id'], $o['owner'], $o['pending'], $s['pan'], $s['sub_type'], $s['type'], $o['success'],
        ]));

        return hash_hmac('sha512', $str, 'hmac_test_secret');
    }

    private function postCallback(array $obj, ?string $hmac = null)
    {
        return $this->postJson('/webhooks/paymob?hmac=' . ($hmac ?? $this->sign($obj)), ['type' => 'TRANSACTION', 'obj' => $obj]);
    }

    public function test_card_order_is_created_unpaid_without_a_receipt_and_reserves_stock(): void
    {
        [$order, , $product] = $this->cardOrder(10);

        $this->assertSame('card', $order->payment_method);
        $this->assertSame('pending_payment', $order->payment_status);
        $this->assertNull($order->receipt_path);
        $this->assertEquals(251.00, (float) $order->total);
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    public function test_card_is_not_offered_or_accepted_when_paymob_is_not_configured(): void
    {
        config(['paymob.enabled' => false]);
        $category = Category::firstOrCreate(['slug' => 'tops'], ['name' => 'Tops']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Shirt', 'price' => 50, 'is_available' => true]);

        $this->actingAs(User::factory()->create())->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->post(route('orders.store'), [
                'name' => 'C', 'phone' => '01000000000', 'address' => 'Cairo street 1',
                'payment_method' => 'card', 'idempotency_key' => (string) Str::uuid(),
            ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::count());
    }

    public function test_pay_redirects_to_paymob_with_the_amount_from_the_database_and_reuses_the_link(): void
    {
        Http::fake(['accept.paymob.com/*' => Http::response(['id' => 'int_1', 'client_secret' => 'cs_abc123', 'intention_order_id' => 555], 201)]);
        [$order, $user] = $this->cardOrder();

        $res = $this->actingAs($user)->post(route('orders.pay', $order));
        $res->assertRedirect();
        $this->assertStringContainsString('/unifiedcheckout/', $res->headers->get('Location'));
        $this->assertStringContainsString('clientSecret=cs_abc123', $res->headers->get('Location'));
        $this->assertStringContainsString('publicKey=pk_test_x', $res->headers->get('Location'));

        Http::assertSent(fn ($r) => $r->url() === 'https://accept.paymob.com/v1/intention/'
            && $r->hasHeader('Authorization', 'Token sk_test_x')
            && $r['amount'] === 25100 && $r['currency'] === 'EGP'
            && $r['special_reference'] === $order->order_number
            && array_sum(array_column($r['items'], 'amount')) === 25100);

        $this->assertSame('555', $order->fresh()->paymob_order_id);

        // Second click: same payment link, no second intention.
        $this->actingAs($user)->post(route('orders.pay', $order))->assertRedirect();
        Http::assertSentCount(1);
    }

    public function test_other_customers_cannot_pay_for_my_order(): void
    {
        [$order] = $this->cardOrder();
        $this->actingAs(User::factory()->create())->post(route('orders.pay', $order))->assertForbidden();
    }

    public function test_valid_signed_callback_marks_the_order_paid_once(): void
    {
        [$order, $user] = $this->cardOrder();
        $order->forceFill(['paymob_order_id' => '555'])->save();
        $obj = $this->callbackObj($order);

        $this->postCallback($obj)->assertOk();
        $this->postCallback($obj)->assertOk(); // Paymob retries: must be harmless

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('987654321', $order->paymob_transaction_id);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(1, $order->histories()->where('type', 'payment')->where('to_value', 'paid')->count());

        $this->actingAs($user)->withSession(['locale' => 'en'])->get(route('orders.show', $order))
            ->assertOk()->assertSee('Thank you for using Vero Market');
    }

    public function test_forged_or_unsigned_callbacks_are_rejected(): void
    {
        [$order] = $this->cardOrder();
        $obj = $this->callbackObj($order);

        $this->postCallback($obj, 'deadbeef')->assertStatus(401);
        $this->postJson('/webhooks/paymob', ['type' => 'TRANSACTION', 'obj' => $obj])->assertStatus(401);
        // Signature is valid for the original amount, but the body was altered afterwards.
        $good = $this->sign($obj);
        $obj['amount_cents'] = 100;
        $this->postCallback($obj, $good)->assertStatus(401);

        $this->assertSame('pending_payment', $order->fresh()->payment_status);
    }

    public function test_paid_amount_must_match_the_order_total(): void
    {
        [$order] = $this->cardOrder();
        $order->forceFill(['paymob_order_id' => '555'])->save();
        $this->postCallback($this->callbackObj($order, ['amount_cents' => 100]))->assertOk();

        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_declined_payment_can_be_retried_and_later_succeeds(): void
    {
        [$order] = $this->cardOrder();
        $order->forceFill(['paymob_order_id' => '555'])->save();
        $this->postCallback($this->callbackObj($order, ['success' => false, 'id' => 111]))->assertOk();
        $this->assertSame('failed', $order->fresh()->payment_status);

        $this->postCallback($this->callbackObj($order, ['id' => 222]))->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_pending_3ds_callback_does_not_change_the_order(): void
    {
        [$order] = $this->cardOrder();
        $order->forceFill(['paymob_order_id' => '555'])->save();
        $this->postCallback($this->callbackObj($order, ['pending' => true, 'success' => false]))->assertOk();
        $this->assertSame('pending_payment', $order->fresh()->payment_status);
    }

    public function test_staff_cannot_mark_a_card_order_paid_by_hand_or_accept_it_unpaid(): void
    {
        [$order] = $this->cardOrder();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $service = app(OrderService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->transition($order, 'accepted', null, $admin);
    }

    public function test_unpaid_card_orders_are_cancelled_and_stock_returned(): void
    {
        [$order, , $product] = $this->cardOrder(10);
        $this->assertSame(8, $product->fresh()->stock_quantity);

        Order::query()->update(['created_at' => now()->subHours(3)]);
        $this->assertSame(1, app(OrderService::class)->cancelUnpaidCardOrders());

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame(0, app(OrderService::class)->cancelUnpaidCardOrders());
    }

    public function test_paid_card_orders_are_never_auto_cancelled(): void
    {
        [$order] = $this->cardOrder();
        $order->forceFill(['paymob_order_id' => '555'])->save();
        $this->postCallback($this->callbackObj($order))->assertOk();

        Order::query()->update(['created_at' => now()->subHours(3)]);
        $this->assertSame(0, app(OrderService::class)->cancelUnpaidCardOrders());
        $this->assertSame('pending', $order->fresh()->status);
    }
    public function test_callback_requires_a_recorded_paymob_order_id(): void
    {
        [$order] = $this->cardOrder();
        $this->postCallback($this->callbackObj($order))->assertStatus(503);
        $this->assertSame('pending_payment', $order->fresh()->payment_status);
    }

    public function test_active_or_uncertain_intention_keeps_the_stock_reserved(): void
    {
        [$order, , $product] = $this->cardOrder();
        $order->forceFill(['gateway_started_at' => now()->subHours(2), 'created_at' => now()->subHours(2)])->save();
        $this->assertSame(0, app(OrderService::class)->cancelUnpaidCardOrders());
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    public function test_a_late_paymob_collection_is_not_a_fulfillable_payment(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        [$order] = $this->cardOrder();
        $order->update(['paymob_order_id' => '555', 'status' => 'cancelled', 'stock_restored' => true]);
        $this->postCallback($this->callbackObj($order))->assertOk();
        $this->assertSame('payment_review', $order->fresh()->payment_status);
        $this->assertTrue($order->fresh()->payment_needs_review);
        $this->assertNull($order->fresh()->paid_at);
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\OrderPaidMail::class);
    }
}
