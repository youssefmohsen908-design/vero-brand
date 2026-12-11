<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\OrderService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stripe webhook (server to server). The customer's return to the store proves nothing; only this signed event
 * marks a Stripe order paid. Deliberately outside the "web" group: no session, no CSRF token.
 */
class StripeWebhookController extends Controller
{
    private const HANDLED = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'];

    public function __invoke(Request $request, OrderService $orders): Response
    {
        $payload = $request->getContent();

        if (! StripeService::validSignature($payload, (string) $request->header('Stripe-Signature'))) {
            ActivityLog::create(['user_id' => null, 'action' => 'payment.webhook_invalid', 'properties' => ['gateway' => 'stripe'],
                'ip_address' => $request->ip()]);

            return response('invalid signature', 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || ! isset($event['type'])) {
            return response('bad request', 400);
        }

        // Other event types are acknowledged and ignored, so Stripe does not retry them.
        if ($event['type'] === 'charge.refunded') {
            $orders->applyStripeRefund($event['data']['object'] ?? []);
        } elseif (in_array($event['type'], self::HANDLED, true)) {
            if ($orders->applyStripeSession($event['type'], $event['data']['object'] ?? []) === null) {
                return response('payment not matched yet', 503);
            }
        }

        return response('ok', 200);
    }
}
