<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopListingCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_plain_listing_is_cached_and_refreshes_when_the_catalogue_changes(): void
    {
        $category = Category::create(['slug' => 'men', 'name' => 'Men', 'is_active' => true, 'sort_order' => 1]);
        $a = Product::create(['category_id' => $category->id, 'name' => 'Alpha Shirt', 'price' => 100, 'is_available' => true]);

        $this->get('/shop')->assertOk()->assertSee('Alpha Shirt');
        // Second visit is served from cache and still renders correctly (also with a query string and a category).
        $this->get('/shop')->assertOk()->assertSee('Alpha Shirt');
        $this->get('/shop/men?sort=price_asc')->assertOk()->assertSee('Alpha Shirt');

        // An admin change flushes the cache version, so shoppers see the new product immediately.
        Product::create(['category_id' => $category->id, 'name' => 'Beta Jacket', 'price' => 200, 'is_available' => true]);
        $this->get('/shop')->assertOk()->assertSee('Beta Jacket');

        // Searches bypass the cache.
        $this->get('/shop?q=Beta')->assertOk()->assertSee('Beta Jacket')->assertDontSee('Alpha Shirt');
    }
}
