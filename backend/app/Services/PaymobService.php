<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paymob Intention API + Unified Checkout.
 * The customer types the card details on Paymob's hosted page; this server only creates the
 * payment (amount comes from the database) and later receives a signed server-to-server callback.
 */
class PaymobService
{
    public function enabled(): bool
    {
        return (bool) config('paymob.enabled');
    }

    /** Creates a payment intention for the order and returns Paymob's response (id, client_secret, intention_order_id). */
    public function createIntention(Order $order, int $attempt): array
    {
        $order->loadMissing('items', 'user');

        $items = [];
        foreach ($order->items as $item) {
            $items[] = [
                'name' => mb_substr($item->quantity . ' x ' . $item->product_name, 0, 250),
                'amount' => (int) round(((float) $item->unit_price) * 100) * (int) $item->quantity,
                'description' => mb_substr((string) $item->product_name, 0, 250),
                'quantity' => 1,
            ];
        }
        if ((float) $order->delivery_fee > 0) {
            $items[] = ['name' => 'Delivery', 'amount' => (int) round(((float) $order->delivery_fee) * 100), 'description' => 'Delivery fee', 'quantity' => 1];
        }

        $amountCents = (int) round(((float) $order->total) * 100);
        // Paymob requires the items to add up to the amount; fall back to one line if rounding ever differs.
        if (array_sum(array_column($items, 'amount')) !== $amountCents) {
            $items = [['name' => 'Order ' . $order->order_number, 'amount' => $amountCents, 'description' => 'Vero Market order', 'quantity' => 1]];
        }

        [$first, $last] = $this->splitName((string) $order->customer_name);
        $email = $order->user?->email ?: config('paymob.fallback_email');
        $phone = (string) $order->phone;
        $billing = [
            'first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone_number' => $phone,
            'country' => 'EG', 'city' => 'NA', 'street' => mb_substr((string) $order->address, 0, 100),
            'building' => 'NA', 'floor' => 'NA', 'apartment' => 'NA', 'state' => 'NA',
        ];

        $response = Http::baseUrl(config('paymob.base_url'))
            ->withHeaders(['Authorization' => 'Token ' . config('paymob.secret_key')])
            ->acceptJson()->asJson()
            ->timeout((int) config('paymob.timeout'))
            ->post('/v1/intention/', [
                'amount' => $amountCents,
                'currency' => 'EGP',
                'payment_methods' => config('paymob.integration_ids'),
                'items' => $items,
                'billing_data' => $billing,
                'customer' => ['first_name' => $first, 'last_name' => $last, 'email' => $email],
                'special_reference' => $attempt > 1 ? $order->order_number . '-R' . $attempt : $order->order_number,
                'notification_url' => url('/webhooks/paymob'),
                'redirection_url' => route('orders.show', $order),
            ]);

        if (! $response->successful() || ! $response->json('client_secret')) {
            // Never log keys or the full body of a customer's request; HTTP status is enough.
            logger()->error('Paymob intention failed', ['order' => $order->order_number, 'status' => $response->status()]);
            throw new RuntimeException('Paymob intention failed');
        }

        return $response->json();
    }

    public function checkoutUrl(string $clientSecret): string
    {
        return config('paymob.base_url') . '/unifiedcheckout/?' . http_build_query([
            'publicKey' => config('paymob.public_key'),
            'clientSecret' => $clientSecret,
        ]);
    }

    /**
     * Verifies the HMAC-SHA512 Paymob puts in ?hmac= on "Transaction processed" callbacks.
     * $obj is the "obj" part of the JSON body. Anyone can POST to the webhook URL, so nothing is trusted before this passes.
     */
    public function hmacValid(array $obj, ?string $received): bool
    {
        $secret = (string) config('paymob.hmac_secret');
        if ($secret === '' || ! is_string($received) || $received === '') {
            return false;
        }

        $s = static fn ($v): string => is_bool($v) ? ($v ? 'true' : 'false') : (is_array($v) ? '' : (string) ($v ?? ''));
        $src = $obj['source_data'] ?? [];

        $signed = implode('', [
            $s($obj['amount_cents'] ?? null), $s($obj['created_at'] ?? null), $s($obj['currency'] ?? null),
            $s($obj['error_occured'] ?? null), $s($obj['has_parent_transaction'] ?? null), $s($obj['id'] ?? null),
            $s($obj['integration_id'] ?? null), $s($obj['is_3d_secure'] ?? null), $s($obj['is_auth'] ?? null),
            $s($obj['is_capture'] ?? null), $s($obj['is_refunded'] ?? null), $s($obj['is_standalone_payment'] ?? null),
            $s($obj['is_voided'] ?? null), $s($obj['order']['id'] ?? null), $s($obj['owner'] ?? null),
            $s($obj['pending'] ?? null), $s($src['pan'] ?? null), $s($src['sub_type'] ?? null),
            $s($src['type'] ?? null), $s($obj['success'] ?? null),
        ]);

        return hash_equals(hash_hmac('sha512', $signed, $secret), strtolower($received));
    }

    /** @return array{0:string,1:string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2) ?: [];

        return [mb_substr($parts[0] ?? 'Customer', 0, 60) ?: 'Customer', mb_substr($parts[1] ?? 'NA', 0, 60) ?: 'NA'];
    }
}
