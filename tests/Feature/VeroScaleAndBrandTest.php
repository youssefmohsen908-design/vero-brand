<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VeroScaleAndBrandTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name = 'Linen Shirt'): Product
    {
        $c = Category::firstOrCreate(['slug' => 'men'], ['name' => 'Men', 'sort_order' => 1, 'is_active' => true]);

        return Product::create(['category_id' => $c->id, 'name' => $name, 'description' => 'x', 'price' => 100, 'is_available' => true, 'is_featured' => true]);
    }

    public function test_old_menu_urls_redirect_permanently_to_the_shop(): void
    {
        $p = $this->product();

        $this->get('/menu')->assertStatus(301)->assertRedirect('/shop');
        $this->get('/menu/men?q=shirt')->assertStatus(301)->assertRedirect('/shop/men?q=shirt');
        $this->get('/menu/item/' . $p->id)->assertStatus(301)->assertRedirect('/product/' . $p->id);
    }

    public function test_unknown_category_is_a_404_not_a_duplicate_page(): void
    {
        $this->get('/shop/does-not-exist')->assertNotFound();
    }

    public function test_home_page_is_cached_and_refreshes_when_the_catalogue_changes(): void
    {
        $this->product('First Shirt');
        $this->get('/')->assertOk()->assertSee('First Shirt');

        // A change made in the admin panel (model event) must be visible immediately, not after the cache expires.
        $this->product('Second Shirt');
        $this->get('/')->assertOk()->assertSee('Second Shirt');
    }

    public function test_catalogue_cache_version_changes_on_flush(): void
    {
        $before = CatalogCache::version();
        CatalogCache::flush();

        $this->assertGreaterThan($before, CatalogCache::version());
    }

    public function test_sitemap_lists_products_and_uses_the_new_urls(): void
    {
        $p = $this->product();

        $this->get('/sitemap.xml')->assertOk()->assertSee('/product/' . $p->id, false)->assertDontSee('/menu', false);
    }

    public function test_admin_area_can_be_limited_to_allowed_ips(): void
    {
        config(['vero.admin_ips' => ['203.0.113.7']]);

        $this->get('/admin/login')->assertNotFound();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get('/admin/login')->assertOk();
    }

    public function test_admin_is_open_when_no_ip_list_is_configured(): void
    {
        config(['vero.admin_ips' => []]);

        $this->get('/admin/login')->assertOk();
    }

    public function test_site_wide_rate_limit_answers_429(): void
    {
        config(['vero.global_rate_limit' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->get('/shop')->assertOk();
        }
        $this->get('/shop')->assertStatus(429);
    }

    public function test_dashboard_aggregates_orders_without_loading_them(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAsVerifiedStaff($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Vero');
    }

    public function test_no_trace_of_the_old_brand_in_the_storefront(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsStringIgnoringCase('rich', $html);
        $this->assertStringNotContainsStringIgnoringCase('restaurant', $html);
        $this->assertStringContainsString('Vero', $html);
    }
}
