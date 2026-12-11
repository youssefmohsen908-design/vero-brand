<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderService;

/**
 * The shopping cart in the session. A line is keyed "productId" (no size/colour choice) or "productId-variantId"
 * (a specific size and colour), so the same product can be bought in several options at once.
 * This class only builds the display; OrderService re-checks everything with locks when the order is placed.
 */
class Cart
{
    public static function key(int $productId, ?int $variantId, ?string $color = null): string
    {
        return $variantId ? $productId . '-' . $variantId
            : ($color === null ? (string) $productId : $productId . '-c-' . hash('sha256', $color));
    }

    /** @return array{0: ?int, 1: ?int} [product id, variant id], or [null, null] for a malformed key */
    public static function parse(string $key): array
    {
        if (! preg_match('/\A([1-9][0-9]*)(?:-([1-9][0-9]*)|-c-[a-f0-9]{64})?\z/', $key, $m)) {
            return [null, null];
        }

        return [(int) $m[1], ! empty($m[2]) ? (int) $m[2] : null];
    }

    /**
     * Display rows. status: ok | choose (size/colour still needed) | out (sold out) | limit (fewer left than requested)
     * | unavailable (removed or hidden). Checkout is blocked while any row is not ok.
     *
     * @return list<array<string, mixed>>
     */
    public static function lines(array $cart): array
    {
        $parsed = [];
        foreach ($cart as $key => $item) {
            [$pid, $vid] = self::parse((string) $key);
            $parsed[(string) $key] = [
                'pid' => $pid, 'vid' => $vid,
                'qty' => max(1, min(50, (int) ($item['quantity'] ?? 1))),
                'color' => isset($item['color']) ? (string) $item['color'] : null,
            ];
        }

        $products = Product::whereIn('id', array_values(array_filter(array_column($parsed, 'pid'))))
            ->withCount('variants')->get()->keyBy('id');
        $variants = ProductVariant::whereIn('id', array_values(array_filter(array_column($parsed, 'vid'))))->get()->keyBy('id');

        $demand = [];
        foreach ($parsed as $line) {
            $stockKey = self::key($line['pid'] ?? 0, $line['vid']);
            $demand[$stockKey] = ($demand[$stockKey] ?? 0) + $line['qty'];
        }
        $rows = [];
        foreach ($parsed as $key => $row) {
            $product = $row['pid'] ? $products->get($row['pid']) : null;
            $variant = $row['vid'] ? $variants->get($row['vid']) : null;
            $status = 'ok';
            $stock = null;

            if ($product === null || ! $product->is_available) {
                $status = 'unavailable';
            } elseif ($row['vid'] !== null) {
                if ($variant === null || (int) $variant->product_id !== (int) $product->id || ! $variant->is_available) {
                    $status = 'unavailable';
                } else {
                    $stock = $variant->stock_quantity;
                }
            } elseif ($product->variants_count > 0) {
                $status = 'choose';
            } else {
                $stock = $product->stock_quantity;
                if ($row['color'] !== null && ! in_array($row['color'], $product->available_colors ?? [], true)) {
                    $status = 'unavailable';
                }
            }

            if ($status === 'ok' && $stock !== null) {
                if ($stock === 0) {
                    $status = 'out';
                } elseif ($stock < $demand[self::key($row['pid'], $row['vid'])]) {
                    $status = 'limit';
                }
            }

            $unit = $product ? (float) $product->price : 0.0;
            $rows[] = [
                'key' => $key,
                'product' => $product,
                'variant' => $variant,
                'quantity' => $row['qty'],
                'unit' => $unit,
                'line' => round($unit * $row['qty'], 2),
                'color' => $variant ? $variant->color : $row['color'],
                'size' => $variant?->size,
                'status' => $status,
                'stock' => $stock,
            ];
        }

        return $rows;
    }

    /** @return array{subtotal: float, discount: float, delivery: float, total: float, free_over: ?float} */
    public static function totals(array $rows, ?Coupon $coupon): array
    {
        $subtotal = round(collect($rows)->sum('line'), 2);
        $discount = ($coupon !== null && $coupon->problem($subtotal) === null) ? $coupon->discountFor($subtotal) : 0.0;
        $delivery = OrderService::deliveryFee($subtotal);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'delivery' => $delivery,
            'total' => round($subtotal - $discount + $delivery, 2),
            'free_over' => config('vero.delivery.free_over') !== null ? (float) config('vero.delivery.free_over') : null,
        ];
    }

    public static function coupon(): ?Coupon
    {
        $code = session('coupon');

        return is_string($code) && $code !== '' ? Coupon::where('code', $code)->first() : null;
    }
}
