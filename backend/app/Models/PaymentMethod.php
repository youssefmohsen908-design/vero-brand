<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $fillable = ['code', 'is_enabled', 'account_name', 'account_number', 'instructions', 'sort_order'];

    // The account number (IBAN / wallet / InstaPay) is encrypted at rest with APP_KEY.
    protected $casts = ['is_enabled' => 'boolean', 'account_number' => 'encrypted'];

    /** Methods customers can currently choose at checkout. */
    public static function enabled()
    {
        return static::where('is_enabled', true)->whereNotIn('code', static::blockedCodes())->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function enabledCodes(): array
    {
        return static::where('is_enabled', true)->whereNotIn('code', static::blockedCodes())->pluck('code')->all();
    }

    /** Methods that can never be offered: no gateway behind them (PayPal) or Paymob keys not configured (card). */
    public static function blockedCodes(): array
    {
        $blocked = (array) config('vero.disabled_payment_methods', []);
        if (! config('paymob.enabled')) {
            $blocked[] = 'card';
        }
        if (! config('stripe.enabled')) {
            $blocked[] = 'stripe';
        }

        return array_values(array_unique($blocked));
    }
}
