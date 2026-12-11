<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Coupon;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Support\Cart;
use App\Models\Product;
use App\Models\User;
use App\Support\OrderMailer;
use App\Support\Receipts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderService
{
    /**
     * Creates an order from the session cart inside one transaction.
     * Products are row-locked (in id order, to avoid deadlocks) so concurrent
     * checkouts cannot oversell limited stock. Totals are always recomputed
     * from the database prices, never from client input.
     */
    public function place(User $user, array $data, ?UploadedFile $receipt, array $cart, string $idempotencyKey): Order
    {
        $isOnline = in_array($data['payment_method'] ?? null, ['card', 'stripe'], true);
        $initialPayment = $isOnline ? 'pending_payment' : 'awaiting_review';
        // Online payments are proven by the gateway, never by an uploaded file.
        $receiptPath = ($isOnline || ! $receipt) ? null : Receipts::store($receipt);

        try {
            $order = DB::transaction(function () use ($user, $data, $cart, $idempotencyKey, $receiptPath, $initialPayment) {
                $lines = $this->lockedLines($cart);

                $subtotalCents = 0;
                foreach ($lines as $line) {
                    $subtotalCents += (int) round(((float) $line['product']->price) * 100) * $line['qty'];
                }
                $subtotal = $subtotalCents / 100;

                // Coupon: checked and counted here, under lock, so it cannot be used beyond its limit.
                $coupon = null;
                $discount = 0.0;
                if (! empty($data['coupon_code'])) {
                    $coupon = Coupon::where('code', Coupon::normalize((string) $data['coupon_code']))->lockForUpdate()->first();
                    $problem = $coupon === null ? 'messages.coupon_invalid' : $coupon->problem($subtotal);
                    if ($problem !== null) {
                        throw ValidationException::withMessages(['coupon' => __($problem)]);
                    }
                    $discount = $coupon->discountFor($subtotal);
                    $coupon->forceFill(['used_count' => $coupon->used_count + 1])->save();
                }

                $deliveryFee = static::deliveryFee($subtotal);

                $order = Order::create([
                    'user_id' => $user->id,
                    'order_number' => 'VRO-' . now()->format('ymd') . '-' . Str::upper(Str::random(6)),
                    'customer_name' => $data['name'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'payment_method' => $data['payment_method'],
                    'subtotal' => $subtotal,
                    'discount_amount' => $discount,
                    'coupon_code' => $coupon?->code,
                    'delivery_fee' => $deliveryFee,
                    'total' => round($subtotal - $discount + $deliveryFee, 2),
                    'status' => 'pending',
                    'payment_status' => $initialPayment,
                    'receipt_path' => $receiptPath,
                    'idempotency_key' => $idempotencyKey,
                ]);

                foreach ($lines as $line) {
                    /** @var Product $product */
                    $product = $line['product'];
                    $variant = $line['variant'];
                    $qty = $line['qty'];

                    $order->items()->create([
                        'product_id' => $product->id,
                        'variant_id' => $variant?->id,
                        'product_name' => $product->name,
                        'unit_price' => $product->price,
                        'quantity' => $qty,
                        'selected_color' => $line['color'],
                        'selected_size' => $variant?->size,
                    ]);

                    if ($variant !== null) {
                        if ($variant->stock_quantity !== null) {
                            $variant->decrement('stock_quantity', $qty);
                        }
                    } elseif ($product->stock_quantity !== null) {
                        $product->decrement('stock_quantity', $qty);
                    }
                }

                $this->record($order, 'status', null, 'pending', $user, null);
                $this->record($order, 'payment', null, $initialPayment, $user, null);

                return $order;
            });

            // After the commit, so the email never describes a rolled-back order.
            // Online payments get their confirmation only once the payment is confirmed (see the gateway methods).
            if (! $order->isOnlinePayment()) {
                OrderMailer::placed($order);
            }

            return $order;
        } catch (Throwable $e) {
            // Do not leave an orphan receipt file behind when the order was not created.
            Receipts::delete($receiptPath);
            throw $e;
        }
    }

    /**
     * Every cart line, checked against stock. Products and variants are locked in id order (no deadlocks).
     * @return list<array{product: Product, variant: ?ProductVariant, qty: int, color: ?string}>
     */
    private function lockedLines(array $cart): array
    {
        $rows = [];
        foreach ($cart as $key => $item) {
            [$pid, $vid] = Cart::parse((string) $key);
            if ($pid === null) {
                throw ValidationException::withMessages(['cart' => __('messages.item_unavailable')]);
            }
            $rows[] = [
                'pid' => $pid, 'vid' => $vid,
                'qty' => max(1, min(50, (int) ($item['quantity'] ?? 1))),
                'color' => isset($item['color']) ? (string) $item['color'] : null,
            ];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['cart' => __('messages.item_unavailable')]);
        }

        $productIds = array_values(array_unique(array_column($rows, 'pid')));
        sort($productIds);
        $products = Product::whereIn('id', $productIds)->where('is_available', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages(['cart' => __('messages.item_unavailable')]);
        }

        $variantIds = array_values(array_unique(array_filter(array_column($rows, 'vid'))));
        sort($variantIds);
        $variants = $variantIds === []
            ? collect()
            : ProductVariant::whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $lines = [];
        $demand = [];
        foreach ($rows as $row) {
            $product = $products->get($row['pid']);
            $variant = null;

            if ($row['vid'] !== null) {
                $variant = $variants->get($row['vid']);
                if ($variant === null || (int) $variant->product_id !== (int) $product->id || ! $variant->is_available) {
                    throw ValidationException::withMessages(['cart' => __('messages.item_unavailable')]);
                }
            } elseif ($product->variants()->exists()) {
                throw ValidationException::withMessages(['cart' => __('messages.choose_option')]);
            } elseif ($row['color'] !== null && ! in_array($row['color'], $product->available_colors ?? [], true)) {
                throw ValidationException::withMessages(['cart' => __('messages.item_unavailable')]);
            }

            $stock = $variant !== null ? $variant->stock_quantity : $product->stock_quantity;
            $stockKey = Cart::key($row['pid'], $row['vid']);
            $demand[$stockKey] = ($demand[$stockKey] ?? 0) + $row['qty'];
            if ($stock !== null && $stock < $demand[$stockKey]) {
                throw ValidationException::withMessages(['cart' => __('messages.out_of_stock', ['name' => $product->name])]);
            }

            $lines[] = [
                'product' => $product,
                'variant' => $variant,
                'qty' => $row['qty'],
                'color' => $variant !== null ? $variant->color : $row['color'],
            ];
        }

        return $lines;
    }

    /**
     * Applies a verified Paymob "transaction processed" callback ($obj = body['obj']).
     * Idempotent: Paymob retries callbacks, and the same transaction must never be applied twice.
     */
    public function applyGatewayResult(array $obj): ?Order
    {
        $paidNow = false;

        $result = DB::transaction(function () use ($obj, &$paidNow) {
            $paymobOrderId = (string) data_get($obj, 'order.id', '');
            $order = $paymobOrderId !== ''
                ? Order::where('paymob_order_id', $paymobOrderId)->lockForUpdate()->first()
                : null;

            if (! $order || $order->payment_method !== 'card') {
                logger()->warning('Paymob callback for unknown order', ['paymob_order' => $paymobOrderId]);

                return null;
            }

            $txId = (string) data_get($obj, 'id', '');
            if ($txId === '') {
                return null;
            }
            $success = data_get($obj, 'success') === true;
            $pending = data_get($obj, 'pending') === true;
            $refunded = data_get($obj, 'is_refunded') === true || data_get($obj, 'is_voided') === true;

            // Replay protection: each (transaction, outcome) is applied once. The marker is written inside this
            // transaction, so if processing fails it is rolled back and Paymob's retry is applied normally.
            if (config('paymob.integration_ids') !== [] && ! in_array((int) data_get($obj, 'integration_id'), config('paymob.integration_ids'), true)) {
                return null;
            }
            $authorizationOnly = data_get($obj, 'is_auth') === true && data_get($obj, 'is_capture') !== true;
            $outcome = $refunded ? 'refunded' : ($pending || $authorizationOnly ? 'pending' : ($success ? 'success' : 'failed'));
            $eventKey = $txId . ':' . $outcome;
            $isNew = DB::table('gateway_events')->insertOrIgnore([
                'event_key' => $eventKey, 'order_id' => $order->id, 'type' => $outcome, 'created_at' => now(),
            ]) > 0;
            if (! $isNew) {
                logger()->info('Paymob callback already processed', ['event' => $eventKey]);

                return $order;
            }

            $expected = (int) round(((float) $order->total) * 100);
            $amount = (int) data_get($obj, 'amount_cents');
            $isEgp = strtoupper((string) data_get($obj, 'currency')) === 'EGP';
            if ($refunded) {
                // Do not infer a Paymob refund amount from an unsigned field.
                if ($success && ! $pending) {
                    $this->reviewPayment($order, 'paymob', $txId, 'refund or void reported; reconcile with provider');
                }

                return $order;
            }
            if ($pending || $authorizationOnly) {
                return $order;
            }
            if (in_array($order->payment_status, ['paid', 'refunded', 'partially_refunded', 'payment_review'], true)) {
                if ($success && (string) $order->paymob_transaction_id !== $txId) {
                    $this->reviewPayment($order, 'paymob', $txId, 'additional successful transaction; reconcile with provider');
                }

                return $order;
            }

            if (! $success) {
                if (in_array($order->payment_status, ['pending_payment', 'failed'], true)) {
                    $this->setGatewayPayment($order, 'failed', null, 'declined by Paymob');
                    ActivityLog::create(['user_id' => null, 'action' => 'payment.declined', 'subject_type' => 'Order',
                        'subject_id' => $order->id, 'properties' => ['order' => $order->order_number], 'ip_address' => null]);
                }

                return $order;
            }

            // Success: the amount and currency must match what this order really costs.
            if ($amount !== $expected || ! $isEgp) {
                logger()->critical('Paymob amount mismatch', ['order' => $order->order_number, 'expected' => $expected, 'got' => data_get($obj, 'amount_cents')]);
                $this->setGatewayPayment($order, 'failed', null, 'amount mismatch');
                ActivityLog::create(['user_id' => null, 'action' => 'payment.amount_mismatch', 'subject_type' => 'Order',
                    'subject_id' => $order->id, 'properties' => ['order' => $order->order_number, 'expected' => $expected,
                    'got' => data_get($obj, 'amount_cents')], 'ip_address' => null]);

                return $order;
            }

            if ($this->cancelledOrRestocked($order)) {
                $this->reviewPayment($order, 'paymob', $txId, 'successful payment after cancellation; refund required');

                return $order;
            }
            $paidNow = true;
            $this->setGatewayPayment($order, 'paid', $txId, null);

            return $order;
        });

        if ($paidNow && $result !== null) {
            OrderMailer::paid($result); // after the commit, once per real payment
        }

        return $result;
    }

    /** Applies a verified Stripe Checkout event. Replays are ignored, the amount must match, and the mail goes out once. */
    public function applyStripeSession(string $type, array $session): ?Order
    {
        $paidNow = false;

        $result = DB::transaction(function () use ($type, $session, &$paidNow) {
            $sessionId = (string) ($session['id'] ?? '');
            $order = $sessionId !== '' ? Order::where('stripe_session_id', $sessionId)->lockForUpdate()->first() : null;
            if (! $order || $order->payment_method !== 'stripe' || $sessionId === '') {
                logger()->warning('Stripe event for unknown order', ['session' => $sessionId, 'type' => $type]);

                return null;
            }

            if ($type === 'checkout.session.completed' && ($session['payment_status'] ?? '') !== 'paid') {
                return $order;
            }
            $outcome = match (true) {
                in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
                    && ($session['payment_status'] ?? '') === 'paid' => 'paid',
                $type === 'checkout.session.expired' => 'expired',
                default => 'failed',
            };

            // Replay protection (same mechanism as Paymob): each session outcome is applied once.
            $isNew = DB::table('gateway_events')->insertOrIgnore([
                'event_key' => 'stripe:' . $sessionId . ':' . $outcome, 'order_id' => $order->id, 'type' => $outcome, 'created_at' => now(),
            ]) > 0;
            if (! $isNew) {
                return $order;
            }

            if ($outcome === 'paid') {
                if (in_array($order->payment_status, ['paid', 'refunded', 'partially_refunded', 'payment_review'], true)) {
                    return $order;
                }

                $expected = (int) round(((float) $order->total) * 100);
                if ((int) ($session['amount_total'] ?? -1) !== $expected || strtolower((string) ($session['currency'] ?? '')) !== StripeService::CURRENCY) {
                    logger()->critical('Stripe amount mismatch', ['order' => $order->order_number, 'expected' => $expected, 'got' => $session['amount_total'] ?? null]);
                    ActivityLog::create(['user_id' => null, 'action' => 'payment.amount_mismatch', 'subject_type' => 'Order',
                        'subject_id' => $order->id, 'properties' => ['order' => $order->order_number, 'gateway' => 'stripe'], 'ip_address' => null]);
                    $this->setGatewayPayment($order, 'failed', null, 'amount mismatch (stripe)');

                    return $order;
                }

                $intent = (string) ($session['payment_intent'] ?? '');
                if ($this->cancelledOrRestocked($order) || $intent === '') {
                    $this->reviewPayment($order, 'stripe', $intent ?: $sessionId, 'successful payment needs reconciliation; order not marked paid');

                    return $order;
                }
                $order->stripe_payment_intent = $intent;
                $refund = $this->stripeRefundRow($intent, $expected);
                $this->setGatewayPayment($order, 'paid', null, null);
                if ($refund->refunded_cents > 0) {
                    $this->recordStripeRefund($order, $refund);
                } else {
                    $paidNow = true;
                }

                return $order;
            }

            if (in_array($order->payment_status, ['pending_payment', 'failed'], true)) {
                $this->setGatewayPayment($order, 'failed', null, $outcome === 'expired' ? 'checkout session expired' : 'payment failed (stripe)');
                ActivityLog::create(['user_id' => null, 'action' => 'payment.declined', 'subject_type' => 'Order',
                    'subject_id' => $order->id, 'properties' => ['order' => $order->order_number, 'gateway' => 'stripe', 'outcome' => $outcome], 'ip_address' => null]);
            }

            return $order;
        });

        if ($paidNow && $result !== null) {
            OrderMailer::paid($result); // after the commit, once per real payment
        }

        return $result;
    }

    public function applyStripeRefund(array $charge): void
    {
        $intent = $charge['payment_intent'] ?? null;
        $amount = $charge['amount'] ?? null;
        $refunded = $charge['amount_refunded'] ?? null;
        if (! is_string($intent) || $intent === '' || strlen($intent) > 120 || ! is_int($amount) || ! is_int($refunded)
            || $refunded <= 0 || $refunded > $amount || ($charge['currency'] ?? null) !== StripeService::CURRENCY) {
            return;
        }

        DB::transaction(function () use ($intent, $amount, $refunded) {
            $row = $this->stripeRefundRow($intent, $amount);
            if ((int) $row->amount_cents === $amount && (int) $row->refunded_cents < $refunded) {
                DB::table('stripe_refund_totals')->where('intent', $intent)->update(['refunded_cents' => $refunded, 'observed_at' => now()]);
            }
        });
        // Separate transaction so order and ledger locks are always acquired in the same order.
        DB::transaction(function () use ($intent, $amount) {
            $order = Order::where('stripe_payment_intent', $intent)->where('payment_method', 'stripe')->lockForUpdate()->first();
            if ($order && $order->paid_at) {
                $this->recordStripeRefund($order, $this->stripeRefundRow($intent, $amount));
            }
        });
    }

    private function stripeRefundRow(string $intent, int $amount): object
    {
        DB::table('stripe_refund_totals')->insertOrIgnore([
            'intent' => $intent, 'amount_cents' => $amount, 'refunded_cents' => 0, 'observed_at' => now(),
        ]);

        return DB::table('stripe_refund_totals')->where('intent', $intent)->lockForUpdate()->first();
    }

    private function recordStripeRefund(Order $order, object $refund): void
    {
        $expected = (int) round(((float) $order->total) * 100);
        if ((int) $refund->amount_cents !== $expected || (int) $refund->refunded_cents > $expected || (int) $refund->refunded_cents <= $order->refunded_cents) {
            return;
        }
        DB::table('stripe_refund_entries')->insert([
            'order_id' => $order->id, 'delta_cents' => (int) $refund->refunded_cents - $order->refunded_cents,
            'created_at' => $refund->observed_at,
        ]);
        $order->refunded_cents = (int) $refund->refunded_cents;
        $order->refunded_at = $refund->observed_at;
        $status = $order->refunded_cents === $expected ? 'refunded' : 'partially_refunded';
        $this->setGatewayPayment($order, $status, null, 'Stripe confirmed cumulative refunds in cents: ' . $order->refunded_cents);
    }

    private function cancelledOrRestocked(Order $order): bool
    {
        return $order->stock_restored || in_array($order->status, ['cancelled', 'rejected'], true);
    }

    private function reviewPayment(Order $order, string $gateway, string $reference, string $reason): void
    {
        // Keep an already recorded payment intact; this separate incident is for operations, not fulfillment.
        $order->forceFill(['payment_needs_review' => true])->save();
        if (! $order->paid_at && $order->payment_status !== 'payment_review') {
            $this->setGatewayPayment($order, 'payment_review', null, $reason);
        }
        ActivityLog::create(['user_id' => null, 'action' => 'payment.reconciliation_required', 'subject_type' => 'Order',
            'subject_id' => $order->id, 'properties' => ['gateway' => $gateway, 'reference' => $reference, 'reason' => $reason], 'ip_address' => null]);
        logger()->critical('Gateway payment requires reconciliation', ['order' => $order->order_number, 'gateway' => $gateway]);
    }

    private function mayReleaseOnlineReservation(Order $order): bool
    {
        if ($order->payment_needs_review || in_array($order->payment_status, ['paid', 'partially_refunded', 'payment_review'], true)) {
            return false;
        }
        if ($order->payment_status === 'refunded' || ! $order->hasGatewayAttempt()) {
            return true;
        }
        // Paymob has no confirmed cancel/check operation wired into this project. Hold instead of restocking on a guess.
        if ($order->payment_method !== 'stripe' || ! $order->stripe_session_id) {
            return false;
        }
        try {
            return app(StripeService::class)->closeUnpaidSession($order->stripe_session_id);
        } catch (Throwable $e) {
            logger()->warning('Stripe checkout could not be closed', ['order' => $order->order_number, 'error_type' => $e::class]);

            return false;
        }
    }

    private function setGatewayPayment(Order $order, string $to, ?string $txId, ?string $note): void
    {
        $from = $order->payment_status;
        $order->payment_status = $to;
        $order->paid_at = $to === 'paid' ? now() : (in_array($to, ['refunded', 'partially_refunded'], true) ? $order->paid_at : null);
        if ($txId !== null) {
            $order->paymob_transaction_id = $txId;
        }
        $order->save();
        $this->record($order, 'payment', $from, $to, null, $note);
    }

    /** Cancels card orders nobody paid for and returns their stock. Returns how many were cancelled. */
    public function cancelUnpaidCardOrders(): int
    {
        $cutoff = now()->subMinutes((int) config('paymob.unpaid_expiry_minutes', 60));
        $count = 0;

        Order::whereIn('payment_method', ['card', 'stripe'])
            ->whereIn('payment_status', ['pending_payment', 'failed'])
            ->where('status', 'pending')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$count) {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate, &$count) {
                        $order = Order::whereKey($candidate->id)->lockForUpdate()->first();
                        // A payment may have landed while we were waiting for the lock.
                        if (! $order || ! $order->canStartPayment($order->payment_method) || ! $this->mayReleaseOnlineReservation($order)) {
                            return;
                        }
                        $this->record($order, 'status', $order->status, 'cancelled', null, 'card payment not completed in time');
                        if ($order->payment_status === 'pending_payment') {
                            $this->record($order, 'payment', 'pending_payment', 'failed', null, 'card payment not completed in time');
                            $order->payment_status = 'failed';
                        }
                        $order->status = 'cancelled';
                        $this->restoreStock($order);
                        $order->save();
                        $count++;
                    });
                }
            });

        return $count;
    }

    /** Delivery fee for a given subtotal, from config/vero.php (never from client input). */
    public static function deliveryFee(float $subtotal): float
    {
        $fee = max(0.0, (float) config('vero.delivery.fee', 0));
        $freeOver = config('vero.delivery.free_over');

        return ($freeOver !== null && $subtotal >= (float) $freeOver) ? 0.0 : round($fee, 2);
    }

    /**
     * Applies a status and/or payment-status change, enforcing the order state
     * machine and payment verification rules, and writes history + activity log.
     */
    public function transition(Order $order, ?string $newStatus, ?string $newPayment, User $actor, ?string $note = null): Order
    {
        [$result, $changes] = DB::transaction(function () use ($order, $newStatus, $newPayment, $actor, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $changes = [];

            if ($newStatus !== null && $newStatus !== $order->status) {
                if (! in_array($newStatus, $order->allowedTransitions(), true)) {
                    throw ValidationException::withMessages(['status' => __('messages.invalid_transition')]);
                }
                // A card order is only worked on once the gateway has confirmed the payment.
                if ($order->isOnlinePayment() && in_array($newStatus, ['accepted', 'preparing', 'ready', 'completed'], true)
                    && ($order->payment_status !== 'paid' || $order->payment_needs_review)) {
                    throw ValidationException::withMessages(['status' => __('messages.card_not_paid_yet')]);
                }
                if ($order->isOnlinePayment() && in_array($newStatus, ['rejected', 'cancelled'], true)
                    && ! $this->mayReleaseOnlineReservation($order)) {
                    throw ValidationException::withMessages(['status' => __('messages.payment_wait')]);
                }
                $this->record($order, 'status', $order->status, $newStatus, $actor, $note);
                $changes['status'] = [$order->status, $newStatus];
                $order->status = $newStatus;

                if (in_array($newStatus, ['rejected', 'cancelled'], true)) {
                    $this->restoreStock($order);
                }
            }

            if ($newPayment !== null && $newPayment !== $order->payment_status) {
                $this->assertPaymentChangeAllowed($order, $newPayment, $actor);
                $this->record($order, 'payment', $order->payment_status, $newPayment, $actor, $note);
                $changes['payment_status'] = [$order->payment_status, $newPayment];
                $order->payment_status = $newPayment;
                $order->paid_at = $newPayment === 'paid' ? now() : null;
            }

            if ($changes !== []) {
                $order->save();
                ActivityLog::record('order.updated', $order, $changes);
            }

            return [$order, $changes];
        });

        if (($changes['status'][1] ?? null) === 'completed') {
            OrderMailer::received($result);
        }
        if (($changes['payment_status'][1] ?? null) === 'paid') {
            OrderMailer::paid($result);
        }

        return $result;
    }

    private function assertPaymentChangeAllowed(Order $order, string $newPayment, User $actor): void
    {
        abort_unless($actor->hasPermission('payments.verify'), 403);

        // Online payments (Stripe, Paymob) are changed only by the gateway's signed callback, never by hand.
        if ($order->isOnlinePayment()) {
            throw ValidationException::withMessages(['payment_status' => __('messages.card_gateway_only')]);
        }

        if ($order->payment_status === 'paid') {
            throw ValidationException::withMessages(['payment_status' => __('messages.payment_locked')]);
        }

        if ($newPayment !== 'paid') {
            return;
        }

        if (in_array($order->status, ['rejected', 'cancelled'], true)) {
            throw ValidationException::withMessages(['payment_status' => __('messages.payment_not_allowed')]);
        }

        if ($order->payment_method === 'cod') {
            // Cash is only collected when the order is on its way / delivered.
            if (! in_array($order->status, ['ready', 'completed'], true)) {
                throw ValidationException::withMessages(['payment_status' => __('messages.payment_not_allowed')]);
            }
        } elseif (! $order->receipt_path) {
            // Transfers/wallets need a receipt to review before payment counts as successful.
            throw ValidationException::withMessages(['payment_status' => __('messages.receipt_required_to_mark_paid')]);
        }
    }

    private function restoreStock(Order $order): void
    {
        if ($order->stock_restored) {
            return;
        }
        foreach ($order->items()->get() as $item) {
            if ($item->variant_id) {
                ProductVariant::whereKey($item->variant_id)->whereNotNull('stock_quantity')->increment('stock_quantity', $item->quantity);
            } elseif ($item->product_id) {
                Product::whereKey($item->product_id)->whereNotNull('stock_quantity')->increment('stock_quantity', $item->quantity);
            }
        }
        if ($order->coupon_code) {
            Coupon::where('code', $order->coupon_code)->where('used_count', '>', 0)->decrement('used_count');
        }
        $order->stock_restored = true;
    }

    private function record(Order $order, string $type, ?string $from, string $to, ?User $actor, ?string $note): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'user_id' => $actor?->id,
            'note' => $note,
        ]);
    }
}
