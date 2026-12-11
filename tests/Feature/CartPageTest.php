<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_page_shows_items_and_the_total(): void
    {
        $cat = Category::create(['name' => 'Grills', 'slug' => 'grills', 'sort_order' => 1, 'is_active' => true]);
        $p = Product::create(['category_id' => $cat->id, 'name' => 'Kofta Plate', 'description' => 'x', 'price' => 120, 'is_available' => true, 'is_featured' => false]);

        $this->withSession(['cart' => [$p->id => ['quantity' => 2]]])
            ->get('/cart')
            ->assertOk()
            ->assertSee('Kofta Plate')
            ->assertSee('240');
    }
}
