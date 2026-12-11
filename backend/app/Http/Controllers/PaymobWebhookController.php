<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\OrderService;
use App\Services\PaymobService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Paymob "Transaction processed callback" (server to server). This is the ONLY thing that marks a card order paid:
 * the browser coming back from Paymob proves nothing. Anyone can call this URL, so the HMAC is checked first.
 */
class PaymobWebhookController extends Controller
{
    public function __invoke(Request $request, PaymobService $paymob, OrderService $orders): Response
    {
        $payload = $request->json()->all();
        $obj = $payload['obj'] ?? null;

        // Other callback kinds (e.g. saved-card tokens) are acknowledged and ignored.
        if (($payload['type'] ?? null) !== 'TRANSACTION' || ! is_array($obj)) {
            return response('ignored', 200);
        }

        $signature = $request->query('hmac');
        if (! is_string($signature) || ! $paymob->hmacValid($obj, $signature)) {
            logger()->warning('Paymob callback with invalid signature', ['ip' => $request->ip()]);
            ActivityLog::create(['user_id' => null, 'action' => 'payment.webhook_invalid', 'properties' => null,
                'ip_address' => $request->ip()]);

            return response('invalid signature', 401);
        }

        // A callback can arrive before the checkout transaction stores the provider ID. Do not lose it.
        if ($orders->applyGatewayResult($obj) === null) {
            return response('payment not matched yet', 503);
        }

        return response('ok', 200);
    }
}
