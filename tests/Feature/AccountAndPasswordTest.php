<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_an_account_keeps_the_financial_records(): void
    {
        $user = User::factory()->create();
        $order = Order::create([
            'user_id' => $user->id, 'order_number' => 'RCH-KEEP-1', 'customer_name' => 'Kept', 'phone' => '0100000000',
            'address' => 'Addr', 'payment_method' => 'cod', 'subtotal' => 25, 'total' => 25,
            'status' => 'completed', 'payment_status' => 'paid',
        ]);
        $order->items()->create(['product_name' => 'Item', 'unit_price' => 25, 'quantity' => 1]);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password-for-tests'])
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => null, 'total' => 25]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id]);
    }

    public function test_staff_accounts_cannot_be_deleted_from_the_profile_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->delete(route('profile.destroy'), ['password' => 'password-for-tests'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_registration_cannot_grant_admin_rights(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Mallory', 'email' => 'mallory@example.com', 'phone' => '01088889999', 'address' => 'Addr',
            'password' => 'longenough-1', 'password_confirmation' => 'longenough-1',
            'is_admin' => 1, 'role' => 'admin',
        ])->assertRedirect();

        $user = User::where('phone', '01088889999')->firstOrFail();
        $this->assertFalse($user->isStaff());
    }
}
