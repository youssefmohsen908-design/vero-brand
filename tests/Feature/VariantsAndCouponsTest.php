<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VariantsAndCouponsTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $category = Category::firstOrCreate(['slug' => 'men'], ['name' => 'Men']);

        return Product::create(['category_id' => $category->id, 'name' => 'Solene Blazer', 'price' => 100, 'is_available' => true]);
    }

    private function payload(): array
    {
        return ['name' => 'Customer', 'phone' => '01000000000', 'address' => 'Cairo street 1',
            'payment_method' => 'cod', 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_each_size_and_colour_keeps_its_own_stock(): void
    {
        $product = $this->product();
        $small = $product->variants()->create(['size' => 'S', 'color' => 'Beige', 'stock_quantity' => 2, 'is_available' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [Cart::key($product->id, $small->id) => ['quantity' => 2]]])
            ->post(route('orders.store'), $this->payload())->assertRedirect();

        $this->assertSame(0, $small->fresh()->stock_quantity);
        $this->assertSame('S', Order::firstOrFail()->items()->firstOrFail()->selected_size);
    }

    public function test_a_sold_out_option_cannot_be_added_or_ordered(): void
    {
        $product = $this->product();
        $sold = $product->variants()->create(['size' => 'M', 'color' => 'Beige', 'stock_quantity' => 0, 'is_available' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('cart.add'), ['product_id' => $product->id, 'variant_id' => $sold->id, 'quantity' => 1])
            ->assertSessionHasErrors('variant');

        $this->actingAs($user)->withSession(['cart' => [Cart::key($product->id, $sold->id) => ['quantity' => 1]]])
            ->post(route('orders.store'), $this->payload())->assertSessionHasErrors('cart');
        $this->assertSame(0, Order::count());
    }

    public function test_a_product_with_options_needs_a_choice_before_checkout(): void
    {
        $product = $this->product();
        $product->variants()->create(['size' => 'L', 'color' => 'Black', 'stock_quantity' => 3, 'is_available' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->get(route('checkout'))->assertOk()->assertViewHas('blocked', true);
    }

    public function test_a_percent_coupon_is_applied_on_the_server_and_counted(): void
    {
        $product = $this->product();
        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'min_subtotal' => 50, 'used_count' => 0, 'is_active' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 2]], 'coupon' => 'SAVE10'])
            ->post(route('orders.store'), $this->payload())->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals(20.00, (float) $order->discount_amount);
        $this->assertEquals(180.00, (float) $order->total);
        $this->assertSame(1, Coupon::where('code', 'SAVE10')->value('used_count'));
    }

    public function test_a_coupon_below_its_minimum_subtotal_is_refused(): void
    {
        $product = $this->product();
        Coupon::create(['code' => 'BIG', 'type' => 'fixed', 'value' => 20, 'min_subtotal' => 500, 'used_count' => 0, 'is_active' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->post(route('cart.coupon.apply'), ['code' => 'BIG'])->assertSessionHasErrors('coupon');
        $this->assertNull(session('coupon'));
    }

    public function test_cancelling_returns_the_option_stock_and_the_coupon_use(): void
    {
        $product = $this->product();
        $small = $product->variants()->create(['size' => 'S', 'color' => 'Beige', 'stock_quantity' => 2, 'is_available' => true]);
        Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 5, 'used_count' => 0, 'is_active' => true]);
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($user)->withSession(['cart' => [Cart::key($product->id, $small->id) => ['quantity' => 2]], 'coupon' => 'ONCE'])
            ->post(route('orders.store'), $this->payload());
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(0, $small->fresh()->stock_quantity);

        app(OrderService::class)->transition($order, 'rejected', null, $admin);

        $this->assertSame(2, $small->fresh()->stock_quantity);
        $this->assertSame(0, Coupon::where('code', 'ONCE')->value('used_count'));
    }
}
