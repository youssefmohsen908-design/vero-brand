<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'min_subtotal', 'max_uses', 'used_count', 'starts_at', 'ends_at', 'is_active'];

    protected $casts = [
        'value' => 'decimal:2', 'min_subtotal' => 'decimal:2', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean',
    ];

    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    /** A translation key explaining why the coupon cannot be used now, or null when it is valid for this subtotal. */
    public function problem(float $subtotal): ?string
    {
        if (! $this->is_active) {
            return 'messages.coupon_inactive';
        }
        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return 'messages.coupon_not_started';
        }
        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return 'messages.coupon_expired';
        }
        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return 'messages.coupon_used_up';
        }
        if ($this->min_subtotal !== null && $subtotal < (float) $this->min_subtotal) {
            return 'messages.coupon_min';
        }

        return null;
    }

    /** The discount in EGP for this subtotal (never more than the subtotal). */
    public function discountFor(float $subtotal): float
    {
        $amount = $this->type === 'percent'
            ? round($subtotal * ((float) $this->value) / 100, 2)
            : (float) $this->value;

        return round(min($amount, $subtotal), 2);
    }
}
