<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $category = Category::create(['name' => 'Salads', 'slug' => 'salads', 'sort_order' => 1, 'is_active' => true]);
        return Product::create(['category_id' => $category->id, 'name' => 'Greek Salad', 'price' => 70, 'is_available' => true, 'is_featured' => false]);
    }

    public function test_admin_can_hide_and_feature_a_product(): void
    {
        $product = $this->product();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAsVerifiedStaff($admin)
            ->patch(route('admin.products.flags', $product), ['is_available' => 0, 'is_featured' => 1])
            ->assertRedirect();

        $product->refresh();
        $this->assertFalse($product->is_available);
        $this->assertTrue($product->is_featured);
    }

    public function test_customer_cannot_update_products(): void
    {
        $product = $this->product();
        $customer = User::factory()->create(['is_admin' => false]);

        $this->actingAs($customer)
            ->patch(route('admin.products.flags', $product), ['is_available' => 0, 'is_featured' => 1])
            ->assertForbidden();

        $this->assertTrue($product->fresh()->is_available);
    }

    public function test_admin_products_page_lists_products(): void
    {
        $this->product();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAsVerifiedStaff($admin)->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Greek Salad');
    }
}
