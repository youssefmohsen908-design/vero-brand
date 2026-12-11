<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    public function start(Order $order, PaymobService $paymob): RedirectResponse
    {
        abort_unless($order->user_id === auth()->id(), 403);
        if (! $paymob->enabled()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => __('messages.card_unavailable')]);
        }

        try {
            [$create, $existing] = DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->canStartPayment('card')) {
                    return [false, null];
                }
                if ($locked->paymob_order_id && $locked->paymob_client_secret && $locked->paymob_intention_at?->gt(now()->subMinutes(50))) {
                    return [false, $locked->paymob_client_secret];
                }
                // No new intention if the old one might have been charged, including an ambiguous API timeout.
                if ($locked->gateway_started_at || $locked->paymob_order_id || $locked->paymob_intention_at || $locked->payment_attempts) {
                    return [false, null];
                }
                $locked->forceFill(['gateway_started_at' => now(), 'payment_attempts' => 1])->save();

                return [true, null];
            });
            $secret = $existing;
            if ($create) {
                $secret = DB::transaction(function () use ($order, $paymob) {
                    $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                    if (! $locked->canStartPayment('card')) {
                        return null;
                    }
                    $intention = $paymob->createIntention($locked, 1);
                    $providerId = (string) ($intention['intention_order_id'] ?? '');
                    if (! preg_match('/\A[0-9]{1,40}\z/', $providerId)) {
                        throw new RuntimeException('Paymob did not return a usable order identifier');
                    }
                    $locked->forceFill([
                        'paymob_client_secret' => $intention['client_secret'], 'paymob_order_id' => $providerId,
                        'paymob_intention_at' => now(),
                    ])->save();

                    return $intention['client_secret'];
                });
            }
            if ($secret !== null) {
                return redirect()->away($paymob->checkoutUrl($secret));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('orders.show', $order)->withErrors(['payment' => __('messages.payment_wait')]);
    }
}
