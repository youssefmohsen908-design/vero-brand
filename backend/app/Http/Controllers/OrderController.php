<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\OrderService;
use App\Support\Cart;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function checkout(): View|RedirectResponse
    {
        $cart = session('cart', []);
        if (empty($cart)) {
            return redirect()->route('shop');
        }

        $rows = Cart::lines($cart);
        $coupon = Cart::coupon();
        $totals = Cart::totals($rows, $coupon);
        // Checkout is blocked while a line needs attention (size missing, sold out, removed).
        $blocked = collect($rows)->contains(fn ($row) => $row['status'] !== 'ok');
        $paymentMethods = PaymentMethod::enabled();

        return view('checkout', compact('rows', 'totals', 'coupon', 'blocked', 'paymentMethods'));
    }

    public function store(StoreOrderRequest $request, OrderService $orders): RedirectResponse
    {
        $user = $request->user();
        $key = $request->validated('idempotency_key');

        // Double submit / refresh: return the order that was already created.
        $existing = Order::where('user_id', $user->id)->where('idempotency_key', $key)->first();
        if ($existing) {
            return redirect()->route('orders.show', $existing);
        }

        $cart = session('cart', []);
        if (empty($cart)) {
            return redirect()->route('shop')->withErrors(['cart' => __('messages.cart_empty')]);
        }

        $data = $request->validated();
        $data['coupon_code'] = Cart::coupon()?->code;

        try {
            $order = $orders->place($user, $data, $request->file('receipt'), $cart, $key);
        } catch (UniqueConstraintViolationException $e) {
            // Two identical submissions raced; the other one won.
            $order = Order::where('user_id', $user->id)->where('idempotency_key', $key)->firstOrFail();
        }

        session()->forget(['cart', 'coupon']);

        return redirect()->route('orders.show', $order)->with('success', __('messages.order_created'));
    }

    public function show(Order $order): View
    {
        abort_unless($order->user_id === auth()->id(), 403);
        $order->load('items', 'histories');

        return view('orders.show', compact('order'));
    }
}
