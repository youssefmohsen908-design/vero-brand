<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com', 'email_verified_at' => now()]);
        $u->forceFill(['role' => 'admin'])->save();

        return $u;
    }

    private function category(): Category
    {
        return Category::create(['name' => 'Desserts', 'slug' => 'desserts', 'sort_order' => 1, 'is_active' => true]);
    }

    // ---- login / logout ---------------------------------------------------

    public function test_guests_are_sent_to_the_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.login'))->assertOk();
    }

    public function test_staff_can_log_in_with_name_phone_and_password_and_log_out(): void
    {
        $admin = $this->admin();

        $this->post(route('admin.login.store'), ['name' => $admin->name, 'phone' => $admin->phone, 'password' => 'password-for-tests'])
            ->assertRedirect(route('admin.login.verify'));
        $code = \App\Support\EmailCodes::issue($admin->email, \App\Support\EmailCodes::LOGIN, $admin->id);
        $this->post(route('admin.login.verify.store'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk();

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_wrong_password_wrong_name_and_customer_accounts_cannot_enter_the_admin_login(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();

        $this->post(route('admin.login.store'), ['name' => $admin->name, 'phone' => $admin->phone, 'password' => 'wrong'])->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post(route('admin.login.store'), ['name' => 'Someone Else', 'phone' => $admin->phone, 'password' => 'password-for-tests'])->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post(route('admin.login.store'), ['name' => $customer->name, 'phone' => $customer->phone, 'password' => 'password-for-tests'])->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_admin_login_accepts_a_differently_formatted_phone_and_name_case(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['name' => 'Vero Admin', 'phone' => '01012345678'])->save();

        $this->post(route('admin.login.store'), ['name' => '  vero   ADMIN ', 'phone' => '010 1234-5678', 'password' => 'password-for-tests'])
            ->assertRedirect(route('admin.login.verify'));
        $code = \App\Support\EmailCodes::issue($admin->email, \App\Support\EmailCodes::LOGIN, $admin->id);
        $this->post(route('admin.login.verify.store'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_storefront_login_does_not_authorize_admin_routes(): void
    {
        $admin = $this->admin();
        $this->post(route('login.store'), ['name' => $admin->name, 'phone' => $admin->phone, 'password' => 'password-for-tests'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.login'))->assertOk();
    }

    // ---- password ---------------------------------------------------------

    public function test_admin_can_change_password(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->put(route('admin.password.update'), [
            'current_password' => 'password-for-tests',
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(\Hash::check('NewStrongPass123', $admin->fresh()->password));
    }

    public function test_password_change_needs_the_current_password(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->put(route('admin.password.update'), [
            'current_password' => 'nope',
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertSessionHasErrors('current_password');
    }

    // ---- products ---------------------------------------------------------

    public function test_admin_can_create_edit_and_delete_a_product_with_an_uploaded_image(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $cat = $this->category();

        $this->actingAsVerifiedStaff($admin)->post(route('admin.products.store'), [
            'category_id' => $cat->id, 'name' => 'Cake', 'description' => 'Sweet', 'price' => '55.50',
            'is_available' => 1, 'is_featured' => 0, 'stock_quantity' => '',
            'image' => UploadedFile::fake()->image('cake.jpg'),
        ])->assertRedirect(route('admin.products.index'));

        $p = Product::firstWhere('name', 'Cake');
        $this->assertNotNull($p);
        $this->assertNull($p->stock_quantity);
        Storage::disk('public')->assertExists($p->image_path);

        $this->actingAsVerifiedStaff($admin)->put(route('admin.products.update', $p), [
            'category_id' => $cat->id, 'name' => 'Cake XL', 'price' => '70', 'is_available' => 1, 'is_featured' => 1, 'stock_quantity' => 4,
        ])->assertRedirect(route('admin.products.index'));
        $p->refresh();
        $this->assertSame('Cake XL', $p->name);
        $this->assertEquals(70, $p->price);
        $this->assertSame(4, $p->stock_quantity);
        Storage::disk('public')->assertExists($p->image_path); // unchanged image is kept

        $path = $p->image_path;
        $this->actingAsVerifiedStaff($admin)->delete(route('admin.products.destroy', $p))->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $p->id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_product_image_can_be_an_https_link_but_not_other_schemes(): void
    {
        $admin = $this->admin();
        $cat = $this->category();
        $base = ['category_id' => $cat->id, 'name' => 'Linked', 'price' => 10, 'is_available' => 1];

        $this->actingAsVerifiedStaff($admin)->post(route('admin.products.store'), $base + ['image_url' => 'https://example.com/a.jpg'])->assertSessionHasNoErrors();
        $p = Product::firstWhere('name', 'Linked');
        $this->assertSame('https://example.com/a.jpg', $p->image_path);
        $this->assertSame('https://example.com/a.jpg', $p->image_url);

        $this->actingAsVerifiedStaff($admin)->post(route('admin.products.store'), ['name' => 'Bad'] + $base + ['image_url' => 'javascript:alert(1)'])->assertSessionHasErrors('image_url');
        $this->actingAsVerifiedStaff($admin)->post(route('admin.products.store'), ['name' => 'Http'] + $base + ['image_url' => 'http://example.com/a.jpg'])->assertSessionHasErrors('image_url');
    }

    public function test_customer_cannot_use_the_admin_product_pages(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.products.store'), [])->assertForbidden();
    }

    // ---- categories -------------------------------------------------------

    public function test_admin_can_add_rename_and_delete_empty_categories_but_not_ones_with_products(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->post(route('admin.categories.store'), ['name' => 'Soups', 'sort_order' => 3, 'is_active' => 1])->assertSessionHasNoErrors();
        $c = Category::firstWhere('name', 'Soups');
        $this->assertNotNull($c);

        $this->actingAsVerifiedStaff($admin)->put(route('admin.categories.update', $c), ['name' => 'Hot Soups', 'sort_order' => 1, 'is_active' => 0]);
        $c->refresh();
        $this->assertSame('Hot Soups', $c->name);
        $this->assertFalse($c->is_active);

        Product::create(['category_id' => $c->id, 'name' => 'Lentil', 'price' => 20]);
        $this->actingAsVerifiedStaff($admin)->delete(route('admin.categories.destroy', $c))->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => $c->id]);

        $c->products()->delete();
        $this->actingAsVerifiedStaff($admin)->delete(route('admin.categories.destroy', $c));
        $this->assertDatabaseMissing('categories', ['id' => $c->id]);
    }

    // ---- banners ----------------------------------------------------------

    public function test_admin_can_add_banners_from_a_file_or_a_link_and_it_needs_one_of_them(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->post(route('admin.banners.store'), ['title' => 'Promo', 'is_active' => 1])->assertSessionHasErrors();

        $this->actingAsVerifiedStaff($admin)->post(route('admin.banners.store'), [
            'title' => 'From device', 'is_active' => 1, 'image' => UploadedFile::fake()->image('b.png'),
        ])->assertSessionHasNoErrors();
        $this->actingAsVerifiedStaff($admin)->post(route('admin.banners.store'), [
            'title' => 'From link', 'is_active' => 1, 'image_url' => 'https://example.com/banner.jpg',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Banner::count());
        $this->assertSame('https://example.com/banner.jpg', Banner::firstWhere('title', 'From link')->image_url);

        $this->get(route('home'))->assertOk()->assertSee('https://example.com/banner.jpg', false);
    }

    public function test_banner_link_must_be_internal_or_https(): void
    {
        $admin = $this->admin();
        $this->actingAsVerifiedStaff($admin)->post(route('admin.banners.store'), [
            'title' => 'X', 'image_url' => 'https://example.com/b.jpg', 'link_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('link_url');
    }

    public function test_admin_can_toggle_and_delete_a_banner(): void
    {
        $admin = $this->admin();
        $b = Banner::create(['title' => 'T', 'image_path' => 'https://example.com/x.jpg', 'is_active' => true]);

        $this->actingAsVerifiedStaff($admin)->patch(route('admin.banners.toggle', $b));
        $this->assertFalse($b->fresh()->is_active);

        $this->actingAsVerifiedStaff($admin)->delete(route('admin.banners.destroy', $b));
        $this->assertDatabaseMissing('banners', ['id' => $b->id]);
    }

    // ---- payment settings -------------------------------------------------

    public function test_admin_can_edit_payment_details_and_customers_see_them_at_checkout(): void
    {
        $admin = $this->admin();
        $this->actingAsVerifiedStaff($admin)->put(route('admin.payments.update'), ['methods' => [
            'cod' => ['is_enabled' => 1],
            'iban' => ['is_enabled' => 1, 'account_name' => 'Vero Co', 'account_number' => 'EG123456789012345678'],
            'instapay' => ['account_number' => 'vero@instapay'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame('EG123456789012345678', PaymentMethod::firstWhere('code', 'iban')->account_number);
        $this->assertFalse(PaymentMethod::firstWhere('code', 'instapay')->is_enabled);

        $cat = $this->category();
        $p = Product::create(['category_id' => $cat->id, 'name' => 'Tea', 'price' => 10, 'is_available' => true]);
        $customer = User::factory()->create();
        $this->actingAs($customer)->withSession(['cart' => [$p->id => ['quantity' => 1]]])
            ->get(route('checkout'))->assertOk()->assertSee('EG123456789012345678')->assertDontSee('vero@instapay');
    }

    public function test_a_disabled_payment_method_cannot_be_used_to_order(): void
    {
        PaymentMethod::where('code', 'paypal')->update(['is_enabled' => false]);
        $cat = $this->category();
        $p = Product::create(['category_id' => $cat->id, 'name' => 'Tea', 'price' => 10, 'is_available' => true]);
        $customer = User::factory()->create();

        $this->actingAs($customer)->withSession(['cart' => [$p->id => ['quantity' => 1]]])
            ->post(route('orders.store'), [
                'name' => 'A', 'phone' => '0100000000', 'address' => 'Somewhere', 'payment_method' => 'paypal',
                'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
            ])->assertSessionHasErrors('payment_method');
    }

    public function test_at_least_one_payment_method_must_stay_enabled(): void
    {
        $admin = $this->admin();
        $this->actingAsVerifiedStaff($admin)->put(route('admin.payments.update'), ['methods' => ['cod' => ['account_name' => 'x']]])
            ->assertSessionHasErrors('methods');
        $this->assertTrue(PaymentMethod::firstWhere('code', 'cod')->is_enabled);
    }

    public function test_only_admins_can_open_payment_settings(): void
    {
        $manager = User::factory()->create();
        $manager->forceFill(['role' => 'manager'])->save();
        $this->actingAsVerifiedStaff($manager)->get(route('admin.payments.edit'))->assertForbidden();
        $this->actingAsVerifiedStaff($this->admin())->get(route('admin.payments.edit'))->assertOk();
    }

    // ---- orders & complaints ---------------------------------------------

    public function test_admin_can_list_and_open_orders(): void
    {
        $customer = User::factory()->create();
        $order = \App\Models\Order::create([
            'user_id' => $customer->id, 'order_number' => 'RCH-ADM-1', 'customer_name' => 'Sara', 'phone' => '0100000000',
            'address' => 'Addr', 'payment_method' => 'cod', 'subtotal' => 30, 'total' => 30, 'status' => 'pending', 'payment_status' => 'awaiting_review',
        ]);
        $order->items()->create(['product_name' => 'Burger', 'unit_price' => 30, 'quantity' => 1]);
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->get(route('admin.orders.index', ['q' => 'Sara']))->assertOk()->assertSee('RCH-ADM-1');
        $this->actingAsVerifiedStaff($admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Burger');
    }

    public function test_admin_can_reply_to_a_complaint_and_the_customer_sees_the_reply(): void
    {
        $customer = User::factory()->create();
        $c = Complaint::create(['user_id' => $customer->id, 'subject' => 'Late order', 'message' => 'It was cold', 'status' => 'open']);
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->get(route('admin.complaints.index'))->assertOk()->assertSee('Late order');
        $this->actingAsVerifiedStaff($admin)->put(route('admin.complaints.update', $c), ['status' => 'resolved', 'admin_reply' => 'Sorry, we refunded you.'])
            ->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame('resolved', $c->status);
        $this->assertSame($admin->id, $c->replied_by);

        $this->actingAs($customer)->get(route('complaints.index'))->assertOk()->assertSee('Sorry, we refunded you.');
    }

    // ---- language (Arabic / English) --------------------------------------

    public function test_language_switch_is_remembered_and_returns_to_the_same_admin_page(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->from(route('admin.orders.index'))->get(route('language.switch', 'en'))
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHas('locale', 'en');
    }

    public function test_admin_panel_renders_in_english_ltr_when_english_is_selected(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->withSession(['locale' => 'en'])->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('lang="en"', false)
            ->assertSee('Orders')
            ->assertSee('Log out')
            ->assertDontSee('تسجيل الخروج');
    }

    public function test_admin_panel_renders_in_arabic_rtl_when_arabic_is_selected(): void
    {
        $admin = $this->admin();

        $this->actingAsVerifiedStaff($admin)->withSession(['locale' => 'ar'])->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('تسجيل الخروج')
            ->assertDontSee('Log out');
    }

    public function test_every_admin_page_renders_in_both_languages(): void
    {
        $admin = $this->admin();
        $product = Product::create(['category_id' => $this->category()->id, 'name' => 'Tee', 'price' => 10, 'is_available' => true]);
        $banner = Banner::create(['title' => 'Sale', 'image_path' => 'https://example.com/a.jpg', 'sort_order' => 1, 'is_active' => true]);

        foreach (['ar', 'en'] as $locale) {
            foreach ([
                route('admin.dashboard'), route('admin.orders.index'), route('admin.complaints.index'),
                route('admin.products.index'), route('admin.products.create'), route('admin.products.edit', $product),
                route('admin.categories.index'), route('admin.banners.index'), route('admin.banners.create'),
                route('admin.banners.edit', $banner), route('admin.payments.edit'), route('admin.activity'),
                route('admin.password.edit'),
            ] as $url) {
                $this->actingAsVerifiedStaff($admin)->withSession(['locale' => $locale])->get($url)->assertOk();
            }
        }
    }

    public function test_admin_login_page_and_flash_messages_follow_the_language(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('admin.login'))->assertOk()->assertSee('Admin login')->assertSee('dir="ltr"', false);
        $this->withSession(['locale' => 'ar'])->get(route('admin.login'))->assertOk()->assertSee('تسجيل الدخول')->assertSee('dir="rtl"', false);

        $admin = $this->admin();
        $this->actingAsVerifiedStaff($admin)->withSession(['locale' => 'en'])
            ->post(route('admin.categories.store'), ['name' => 'Hoodies', 'sort_order' => 1, 'is_active' => 1])
            ->assertSessionHas('success', 'Category added.');
        $this->actingAsVerifiedStaff($admin)->withSession(['locale' => 'ar'])
            ->post(route('admin.categories.store'), ['name' => 'Jackets', 'sort_order' => 2, 'is_active' => 1])
            ->assertSessionHas('success', 'تمت إضافة القسم.');
    }

    public function test_admin_language_files_have_identical_keys(): void
    {
        $ar = require resource_path('lang/ar/admin.php');
        $en = require resource_path('lang/en/admin.php');

        $this->assertSame(array_keys($ar), array_keys($en));
        foreach ($ar as $key => $text) {
            preg_match_all('/:[a-z]+/', $text, $a);
            preg_match_all('/:[a-z]+/', $en[$key], $e);
            $this->assertEqualsCanonicalizing($a[0], $e[0], "Placeholders differ for admin.$key");
        }
    }
}
