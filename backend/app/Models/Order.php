<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'discount_amount', 'coupon_code',
        'user_id', 'order_number', 'customer_name', 'phone', 'address', 'payment_method',
        'subtotal', 'delivery_fee', 'total', 'status', 'payment_status', 'receipt_path',
        'idempotency_key', 'paid_at', 'stock_restored',
        'paymob_order_id', 'paymob_client_secret', 'paymob_transaction_id', 'paymob_intention_at', 'payment_attempts',
        'stripe_session_id', 'stripe_payment_intent', 'gateway_started_at', 'refunded_at', 'refunded_cents', 'payment_needs_review',
    ];

    protected $hidden = ['paymob_client_secret'];

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'paid_at' => 'datetime',
        'gateway_started_at' => 'datetime',
        'refunded_at' => 'datetime',
        'refunded_cents' => 'integer',
        'paymob_intention_at' => 'datetime',
        'stock_restored' => 'boolean',
        'payment_needs_review' => 'boolean',
        // Paymob client secret of a card order: encrypted at rest, never sent in JSON (see $hidden).
        'paymob_client_secret' => 'encrypted',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function canStartPayment(string $method): bool
    {
        return $this->payment_method === $method && $this->status === 'pending' && ! $this->stock_restored && ! $this->payment_needs_review
            && in_array($this->payment_status, ['pending_payment', 'failed'], true);
    }

    public function hasGatewayAttempt(): bool
    {
        return (bool) ($this->gateway_started_at || $this->stripe_session_id || $this->paymob_order_id
            || $this->paymob_intention_at || $this->payment_attempts);
    }

    /** Paid online (Stripe or Paymob): the payment is confirmed by the gateway's signed callback, never by hand. */
    public function isOnlinePayment(): bool
    {
        return in_array($this->payment_method, ['card', 'stripe'], true);
    }

    /** @return list<string> */
    public function allowedTransitions(): array
    {
        return config('vero.order_transitions.' . $this->status, []);
    }
}
