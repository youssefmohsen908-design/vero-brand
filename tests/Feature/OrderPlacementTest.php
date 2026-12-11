<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderPlacementTest extends TestCase
{
    use RefreshDatabase;

    private function product(float $price = 50, ?int $stock = null): Product
    {
        $category = Category::firstOrCreate(['slug' => 'meals'], ['name' => 'Meals']);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Test Burger', 'price' => $price,
            'is_available' => true, 'stock_quantity' => $stock,
        ]);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Customer', 'phone' => '01000000000', 'address' => 'Cairo, test street 1',
            'payment_method' => 'cod', 'idempotency_key' => (string) Str::uuid(),
        ], $override);
    }

    public function test_order_total_is_computed_from_database_prices(): void
    {
        $product = $this->product(50);
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 3]]])
            ->post(route('orders.store'), $this->payload(['total' => 1]))
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertEquals(150.00, (float) $order->total);
        $this->assertSame('pending', $order->status);
        $this->assertSame('awaiting_review', $order->payment_status);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'type' => 'status', 'to_value' => 'pending']);
    }

    public function test_double_submit_creates_only_one_order(): void
    {
        $product = $this->product(20, 10);
        $user = User::factory()->create();
        $payload = $this->payload();

        $this->actingAs($user)->withSession(['cart' => [$product->id => ['quantity' => 2]]])
            ->post(route('orders.store'), $payload);
        $this->actingAs($user)->post(route('orders.store'), $payload)->assertRedirect();

        $this->assertSame(1, Order::count());
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    public function test_insufficient_stock_blocks_the_order(): void
    {
        $product = $this->product(20, 1);

        $this->actingAs(User::factory()->create())
            ->withSession(['cart' => [$product->id => ['quantity' => 2]]])
            ->post(route('orders.store'), $this->payload())
            ->assertSessionHasErrors('cart');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_transfer_payment_requires_a_receipt(): void
    {
        $product = $this->product();

        $this->actingAs(User::factory()->create())
            ->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->post(route('orders.store'), $this->payload(['payment_method' => 'instapay']))
            ->assertSessionHasErrors('receipt');

        $this->assertSame(0, Order::count());
    }

    public function test_receipt_must_be_an_image_or_pdf(): void
    {
        Storage::fake('private');
        $product = $this->product();

        $this->actingAs(User::factory()->create())
            ->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->post(route('orders.store'), $this->payload([
                'payment_method' => 'instapay',
                'receipt' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
            ]))
            ->assertSessionHasErrors('receipt');

        $this->assertSame(0, Order::count());
    }

    public function test_valid_receipt_is_stored_privately_and_payment_stays_unverified(): void
    {
        Storage::fake('private');
        $product = $this->product();

        $this->actingAs(User::factory()->create())
            ->withSession(['cart' => [$product->id => ['quantity' => 1]]])
            ->post(route('orders.store'), $this->payload([
                'payment_method' => 'instapay',
                'receipt' => UploadedFile::fake()->image('receipt.png'),
            ]))
            ->assertRedirect();

        $order = Order::firstOrFail();
        Storage::disk('private')->assertExists($order->receipt_path);
        $this->assertSame('awaiting_review', $order->payment_status);
        $this->assertNull($order->paid_at);
    }

    public function test_guest_cannot_place_an_order(): void
    {
        $this->post(route('orders.store'), $this->payload())->assertRedirect(route('login'));
    }
}
