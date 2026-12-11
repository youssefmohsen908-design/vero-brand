<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\StripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class StripeCheckoutController extends Controller
{
    public function start(Order $order, StripeService $stripe): RedirectResponse
    {
        abort_unless($order->user_id === auth()->id(), 403);
        if (! $stripe->enabled()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => __('messages.stripe_unavailable')]);
        }

        try {
            // Persist before the remote call so even a timeout or worker crash cannot free the reservation.
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->canStartPayment('stripe') && ! $locked->stripe_session_id && ! $locked->gateway_started_at && ! $locked->payment_attempts) {
                    $locked->forceFill(['gateway_started_at' => now(), 'payment_attempts' => 1])->save();
                }
            });
            $url = DB::transaction(function () use ($order, $stripe) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->canStartPayment('stripe')) {
                    return null;
                }
                if ($locked->stripe_session_id) {
                    $session = $stripe->retrieveSession($locked->stripe_session_id);
                    // In particular, a complete session waiting for its webhook is never replaced.
                    return ($session['status'] ?? null) === 'open' ? ($session['url'] ?? null) : null;
                }
                // Bounded replay, with identical request fields and the same Stripe idempotency key.
                if (! $locked->gateway_started_at || $locked->gateway_started_at->lt(now()->subMinutes(20))) {
                    return null;
                }
                $session = $stripe->createCheckoutSession($locked);
                if (empty($session['id']) || empty($session['url'])) {
                    throw new RuntimeException('Stripe did not return a checkout session');
                }
                $locked->forceFill(['stripe_session_id' => (string) $session['id']])->save();

                return (string) $session['url'];
            });
            if ($url !== null) {
                return redirect()->away($url);
            }
        } catch (Throwable $e) {
            // HTTP exceptions can contain sensitive hosted checkout data. Keep diagnostics minimal.
            logger()->warning('Stripe checkout could not be confirmed', ['order' => $order->order_number, 'error_type' => $e::class]);
        }

        return redirect()->route('orders.show', $order)->withErrors(['payment' => __('messages.payment_wait')]);
    }
}
