<?php

// Stripe Checkout (hosted page) for Visa / Mastercard. Card numbers are typed on Stripe's page, never on this server.
$secretKey = (string) env('STRIPE_SECRET_KEY', '');
$webhookSecret = (string) env('STRIPE_WEBHOOK_SECRET', '');

$currency = strtolower((string) env('STRIPE_CURRENCY', 'egp'));

return [
    'secret_key' => $secretKey,
    'webhook_secret' => $webhookSecret,
    'api_base' => 'https://api.stripe.com/v1',
    // Must match the currency of the prices. The amounts are sent as they are, so EGP stays EGP.
    'currency' => $currency,
    'enabled' => $secretKey !== '' && $webhookSecret !== '' && $currency === 'egp',
    'timeout' => 15,
];
