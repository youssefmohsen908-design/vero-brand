<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Talks to Stripe's REST API directly (no SDK), and checks the signature of Stripe's webhooks.
 * Only the amounts and the order reference are sent; card data never reaches this server.
 */
class StripeService
{
    /** Checks "Stripe-Signature: t=...,v1=..." against the raw body (HMAC-SHA256), with a 5-minute window. */
    public static function validSignature(string $payload, string $header, int $tolerance = 300): bool
    {
        $secret = (string) config('stripe.webhook_secret');
        if ($secret === '' || $header === '') {
            return false;
        }

        $timestamp = 0;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === 0 || $signatures === [] || abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public const CURRENCY = 'egp';

    public function enabled(): bool
    {
        return (bool) config('stripe.enabled') && config('stripe.currency') === self::CURRENCY;
    }

    /** Creates a hosted Checkout page for the order total (one line, so it matches the order exactly). */
    public function createCheckoutSession(Order $order): array
    {
        $data = [
            'mode' => 'payment',
            'success_url' => route('orders.show', $order) . '?paid=1',
            'cancel_url' => route('orders.show', $order),
            'expires_at' => $order->gateway_started_at->copy()->addMinutes(60)->timestamp,
            'client_reference_id' => (string) $order->id,
            'payment_method_types' => ['card'],
            'metadata' => ['order_number' => $order->order_number],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => self::CURRENCY,
                    'unit_amount' => (int) round(((float) $order->total) * 100),
                    'product_data' => ['name' => 'Vero ' . $order->order_number],
                ],
            ]],
        ];
        return $this->http()
            ->withHeaders(['Idempotency-Key' => 'vero-checkout-' . $order->order_number])
            ->post('/checkout/sessions', $data)
            ->throw()
            ->json();
    }

    /** Returns the session, or null when Stripe does not know it. */
    public function retrieveSession(string $sessionId): ?array
    {
        $response = $this->http()->get('/checkout/sessions/' . rawurlencode($sessionId));

        return $response->successful() ? $response->json() : null;
    }

    /** Release stock only when Stripe confirms the checkout can no longer be paid. */
    public function closeUnpaidSession(string $sessionId): bool
    {
        $session = $this->retrieveSession($sessionId);
        if (($session['status'] ?? null) === 'open' && ($session['payment_status'] ?? null) === 'unpaid') {
            $response = $this->http()->post('/checkout/sessions/' . rawurlencode($sessionId) . '/expire');
            $session = $response->successful() ? $response->json() : $this->retrieveSession($sessionId);
        }

        return ($session['status'] ?? null) === 'expired' && ($session['payment_status'] ?? null) === 'unpaid';
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth((string) config('stripe.secret_key'), '')
            ->baseUrl((string) config('stripe.api_base'))
            ->timeout((int) config('stripe.timeout', 15))
            ->asForm()
            ->acceptJson();
    }
}
