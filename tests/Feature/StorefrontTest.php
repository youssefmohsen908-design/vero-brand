<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $slug = 'grills'): Category
    {
        return Category::firstOrCreate(['slug' => $slug], ['name' => 'Grills', 'sort_order' => 1, 'is_active' => true]);
    }

    private function product(array $attrs = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $this->category()->id,
            'name' => 'Kofta Plate',
            'description' => 'Grilled kofta with rice',
            'price' => 120,
            'is_available' => true,
            'is_featured' => false,
        ], $attrs));
    }

    public function test_shop_search_matches_name_and_hides_unavailable_items(): void
    {
        $this->product(['name' => 'Kofta Plate']);
        $this->product(['name' => 'Chicken Wrap', 'description' => 'Crispy chicken in a warm wrap', 'price' => 90]);
        $this->product(['name' => 'Kofta Hidden', 'is_available' => false]);

        $this->get('/shop?q=kofta')
            ->assertOk()
            ->assertSee('Kofta Plate')
            ->assertDontSee('Chicken Wrap')
            ->assertDontSee('Kofta Hidden');
    }

    public function test_shop_search_treats_wildcards_literally(): void
    {
        $this->product(['name' => 'Kofta Plate']);
        $this->get('/shop?q=%25')->assertOk()->assertDontSee('Kofta Plate');
    }

    public function test_shop_price_filter_and_sort(): void
    {
        $this->product(['name' => 'Cheap Item', 'price' => 30]);
        $this->product(['name' => 'Mid Item', 'price' => 80]);
        $this->product(['name' => 'Pricey Item', 'price' => 300]);

        $this->get('/shop?min=50&max=200&sort=price_asc')
            ->assertOk()
            ->assertSee('Mid Item')
            ->assertDontSee('Cheap Item')
            ->assertDontSee('Pricey Item');
    }

    public function test_shop_rejects_invalid_filter_values(): void
    {
        $this->get('/shop?sort=DROP_TABLE')->assertSessionHasErrors('sort');
    }

    public function test_product_detail_page_shows_available_item(): void
    {
        $product = $this->product();
        $this->get(route('shop.item', $product))->assertOk()->assertSee('Grilled kofta with rice');
    }

    public function test_product_detail_page_is_404_for_unavailable_item(): void
    {
        $product = $this->product(['is_available' => false]);
        $this->get(route('shop.item', $product))->assertNotFound();
    }

    public function test_homepage_shows_featured_items_and_only_safe_banner_links(): void
    {
        $this->product(['name' => 'Star Dish', 'is_featured' => true]);
        \App\Models\Banner::create(['title' => 'Safe Banner', 'image_path' => 'banners/a.jpg', 'link_url' => '/shop', 'is_active' => true, 'sort_order' => 1]);
        \App\Models\Banner::create(['title' => 'Unsafe Banner', 'image_path' => 'banners/b.jpg', 'link_url' => 'javascript:alert(1)', 'is_active' => true, 'sort_order' => 2]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Star Dish')
            ->assertSee('Safe Banner')
            ->assertDontSee('javascript:alert', false);
    }

    public function test_assistant_answers_with_real_price_from_database(): void
    {
        $this->product(['name' => 'Kofta Plate', 'price' => 120]);

        $this->postJson('/assistant/message', ['message' => 'كم سعر Kofta Plate؟'])
            ->assertOk()
            ->assertJsonPath('local', true)
            ->assertJsonPath('link', '/product/'.Product::first()->id)
            ->assertJsonFragment(['reply' => '«Kofta Plate» سعره 120.00 جنيه حسب أسعار المتجر الحالية. الوصف: Grilled kofta with rice اضغط الرابط لعرض المنتج.']);
    }

    public function test_checkout_summary_uses_cart_items_and_totals(): void
    {
        $product = $this->product(['name' => 'Kofta Plate', 'price' => 120]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/cart/items', ['product_id' => $product->id, 'quantity' => 2]);

        $this->actingAs($user)->get('/checkout')
            ->assertOk()
            ->assertSee('2 × Kofta Plate')
            ->assertSee('240.00');
    }

    public function test_header_shows_vero_and_the_taskbar_links(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Vero')
            ->assertSee(route('about'), false)
            ->assertSee(route('shop', 'youth'), false)
            ->assertSee(route('shop', 'men'), false)
            ->assertSee(route('shop', 'women'), false)
            ->assertSee(route('shop', 'kids'), false)
            ->assertSee(route('shop', 'trends'), false);
    }

    public function test_home_banner_slider_renders_the_three_banners(): void
    {
        foreach ([1, 2, 3] as $n) {
            \App\Models\Banner::create(['title' => 'Banner '.$n, 'image_path' => 'banners/'.$n.'.jpg', 'link_url' => '/shop', 'is_active' => true, 'sort_order' => $n]);
        }

        $this->get('/')->assertOk()->assertSee('data-vero-slider', false)
            ->assertSee('Banner 1')->assertSee('Banner 2')->assertSee('Banner 3');
    }

    public function test_about_page_is_available(): void
    {
        $this->get(route('about'))->assertOk()->assertSee('Vero');
    }

    public function test_assistant_replies_to_hi_in_english_and_how_are_you_in_arabic(): void
    {
        $this->postJson('/assistant/message', ['message' => 'hi'])
            ->assertOk()->assertJsonPath('local', true)
            ->assertJsonFragment(['reply' => "Hello and welcome to Vero! I'm the AI assistant of the Vero brand. I can help you reach our sections, products, support and returns. Ask me anything about Vero and I'll reply."]);

        $reply = $this->postJson('/assistant/message', ['message' => 'كيف حالك؟'])->assertOk()->json('reply');
        $this->assertTrue(\App\Services\AiStoreAssistant::isArabic($reply));
    }

    public function test_assistant_finds_products_by_keyword_in_both_languages(): void
    {
        $this->product(['name' => 'Linen Shirt', 'price' => 450]);

        $en = $this->postJson('/assistant/message', ['message' => 'Do you have a shirt?'])->assertOk();
        $this->assertStringContainsString('Linen Shirt', $en->json('reply'));
        $this->assertStringContainsString('450.00 EGP', $en->json('reply'));
        $en->assertJsonPath('link', '/product/' . Product::first()->id);

        $this->product(['name' => 'Cotton Shirt', 'price' => 300]);
        $many = $this->postJson('/assistant/message', ['message' => 'عندكم shirt؟'])->assertOk();
        $this->assertStringContainsString('جنيه', $many->json('reply'));
        $many->assertJsonPath('link', '/shop?q=shirt');
    }

    public function test_assistant_does_not_match_unrelated_questions_to_products(): void
    {
        $this->product(['name' => 'Linen Shirt', 'description' => 'what a lovely day']);

        $reply = $this->postJson('/assistant/message', ['message' => 'what is the capital of France'])->assertOk()->json('reply');
        $this->assertStringContainsString("I'm sorry", $reply);
    }
}
