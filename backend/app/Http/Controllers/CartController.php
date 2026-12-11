<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(): View
    {
        $rows = Cart::lines(session('cart', []));
        $coupon = Cart::coupon();
        $totals = Cart::totals($rows, $coupon);
        $couponProblem = $coupon?->problem($totals['subtotal']);

        return view('cart.index', compact('rows', 'totals', 'coupon', 'couponProblem'));
    }

    public function add(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'variant_id' => 'nullable|integer|exists:product_variants,id',
            'quantity' => 'nullable|integer|min:1|max:50',
            'color' => 'nullable|string|max:40',
        ]);

        $product = Product::where('is_available', true)->findOrFail($d['product_id']);
        $variant = null;
        $color = null;

        if (! empty($d['variant_id'])) {
            $variant = ProductVariant::where('product_id', $product->id)->findOrFail($d['variant_id']);
            if (! $variant->isPurchasable()) {
                return back()->withErrors(['variant' => __('messages.variant_unavailable')]);
            }
        } elseif ($product->variants()->exists()) {
            return back()->withErrors(['variant' => __('messages.choose_option')]);
        } elseif (! empty($d['color'])) {
            abort_unless(in_array($d['color'], $product->available_colors ?? [], true), 422);
            $color = $d['color'];
        }

        $key = Cart::key($product->id, $variant?->id, $color);
        $cart = session('cart', []);
        // Keeps the session small and the cart page fast however a client behaves (each line is already capped at 50 units).
        if (! isset($cart[$key]) && count($cart) >= (int) config('vero.cart_max_lines', 100)) {
            return back()->withErrors(['quantity' => __('messages.cart_too_many')]);
        }
        $wanted = min(50, (int) ($cart[$key]['quantity'] ?? 0) + (int) ($d['quantity'] ?? 1));

        // Never add more than the option has left.
        $stock = $variant !== null ? $variant->stock_quantity : $product->stock_quantity;
        if ($stock !== null && $wanted + $this->otherDemand($cart, $key) > $stock) {
            return back()->withErrors(['quantity' => __('messages.only_n_left', ['n' => $stock])]);
        }

        $cart[$key] = ['quantity' => $wanted] + ($color !== null ? ['color' => $color] : []);
        session(['cart' => $cart]);

        return back()->with('success', __('messages.added_to_cart'));
    }

    public function update(Request $request, string $line): RedirectResponse
    {
        $d = $request->validate(['quantity' => 'required|integer|min:1|max:50']);
        $cart = session('cart', []);
        if (! isset($cart[$line])) {
            return back();
        }

        $stock = $this->stockFor($line);
        if ($stock !== null && $d['quantity'] + $this->otherDemand($cart, $line) > $stock) {
            return back()->withErrors(['quantity' => __('messages.only_n_left', ['n' => $stock])]);
        }

        $cart[$line]['quantity'] = $d['quantity'];
        session(['cart' => $cart]);

        return back();
    }

    public function remove(string $line): RedirectResponse
    {
        $cart = session('cart', []);
        unset($cart[$line]);
        session(['cart' => $cart]);

        return back();
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $d = $request->validate(['code' => 'required|string|max:40']);
        $coupon = Coupon::where('code', Coupon::normalize($d['code']))->first();
        if ($coupon === null) {
            return back()->withErrors(['coupon' => __('messages.coupon_invalid')]);
        }

        $subtotal = Cart::totals(Cart::lines(session('cart', [])), null)['subtotal'];
        $problem = $coupon->problem($subtotal);
        if ($problem !== null) {
            return back()->withErrors(['coupon' => __($problem)]);
        }

        session(['coupon' => $coupon->code]);

        return back()->with('success', __('messages.coupon_applied'));
    }

    public function removeCoupon(): RedirectResponse
    {
        session()->forget('coupon');

        return back();
    }

    private function otherDemand(array $cart, string $line): int
    {
        $scope = Cart::parse($line);
        $total = 0;
        foreach ($cart as $key => $row) {
            if ((string) $key !== $line && Cart::parse((string) $key) === $scope) {
                $total += (int) $row['quantity'];
            }
        }

        return $total;
    }

    /** Units left for a cart line, or null when the stock is not tracked. */
    private function stockFor(string $line): ?int
    {
        [$pid, $vid] = Cart::parse($line);
        if ($vid !== null) {
            return ProductVariant::whereKey($vid)->value('stock_quantity');
        }

        return $pid !== null ? Product::whereKey($pid)->value('stock_quantity') : null;
    }
}
