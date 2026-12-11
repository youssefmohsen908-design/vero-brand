<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $extra = []): User
    {
        $u = User::factory()->create(['is_admin' => true]);
        $u->forceFill(['role' => 'admin'] + $extra)->save();

        return $u;
    }

    // ---- error pages, SEO, legal -----------------------------------------

    public function test_unknown_page_shows_the_custom_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('الصفحة غير موجودة');
    }

    public function test_robots_and_sitemap_are_served_by_the_app(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin', false)->assertSee('Sitemap:', false);

        $cat = Category::create(['name' => 'Grills', 'slug' => 'grills', 'sort_order' => 1, 'is_active' => true]);
        $p = Product::create(['category_id' => $cat->id, 'name' => 'Kebab', 'price' => 100, 'is_available' => true]);
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('shop.item', $p), false);
    }

    public function test_privacy_and_terms_pages_exist(): void
    {
        $this->get(route('privacy'))->assertOk();
        $this->get(route('terms'))->assertOk();
    }

    // ---- anti-bot ----------------------------------------------------------

    public function test_forms_reject_bots_when_the_human_check_is_on(): void
    {
        config(['vero.human_check' => true]);
        $data = ['name' => 'Bot', 'email' => 'bot@example.com', 'phone' => '01066667777', 'address' => 'x',
            'password' => 'GoodPassw0rd99', 'password_confirmation' => 'GoodPassw0rd99'];

        // no token at all
        $this->post(route('register.store'), $data)->assertSessionHasErrors('human');
        // honeypot filled
        $this->post(route('register.store'), $data + ['website' => 'http://spam', '_hc' => Crypt::encryptString((string) (time() - 60))])
            ->assertSessionHasErrors('human');
        // submitted instantly
        $this->post(route('register.store'), $data + ['_hc' => Crypt::encryptString((string) time())])->assertSessionHasErrors('human');
        $this->assertDatabaseMissing('users', ['phone' => '01066667777']);

        // a real person (form open for a minute)
        $this->post(route('register.store'), $data + ['_hc' => Crypt::encryptString((string) (time() - 60))])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['phone' => '01066667777']);
    }

    // ---- delivery fee, PayPal ----------------------------------------------

    public function test_delivery_fee_follows_config_and_free_threshold(): void
    {
        config(['vero.delivery.fee' => 30, 'vero.delivery.free_over' => null]);
        $this->assertSame(30.0, OrderService::deliveryFee(100));

        config(['vero.delivery.free_over' => 200]);
        $this->assertSame(30.0, OrderService::deliveryFee(199.99));
        $this->assertSame(0.0, OrderService::deliveryFee(200));
    }

    public function test_paypal_cannot_be_enabled_without_a_gateway(): void
    {
        $admin = $this->admin();
        $input = [];
        foreach (PaymentMethod::all() as $m) {
            $input[$m->code] = ['is_enabled' => 1, 'account_name' => '', 'account_number' => '', 'instructions' => ''];
        }
        $this->actingAsVerifiedStaff($admin)->put(route('admin.payments.update'), ['methods' => $input]);
        $this->assertFalse((bool) PaymentMethod::where('code', 'paypal')->value('is_enabled'));
    }
}
