<?php

namespace App\Support;

use App\Mail\OrderPaidMail;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderReceivedMail;
use App\Models\Order;
use Illuminate\Mail\Mailable;

/** Order emails go through Brevo, and only to customers whose email is confirmed. */
class OrderMailer
{
    public static function placed(Order $order): void
    {
        self::send($order, new OrderPlacedMail($order));
    }

    public static function received(Order $order): void
    {
        self::send($order, new OrderReceivedMail($order));
    }

    /** Payment confirmed (card through Paymob, or a transfer verified by the admin). */
    public static function paid(Order $order): void
    {
        self::send($order, new OrderPaidMail($order));
    }

    private static function send(Order $order, Mailable $mail): void
    {
        $order->loadMissing('user', 'items');
        $user = $order->user;

        if (! $user?->hasRealVerifiedEmail()) {
            return;
        }

        MailDelivery::send('brevo', $user->email, $mail);
    }
}
