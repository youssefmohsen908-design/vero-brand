<?php

// Paymob (Accept) card payments: Intention API + Unified Checkout (hosted page).
// Card numbers / CVV are typed on Paymob's own secure page, never on this server (PCI DSS).
$integrationIds = array_values(array_filter(array_map('intval', explode(',', (string) env('PAYMOB_INTEGRATION_IDS', '')))));
$secretKey = (string) env('PAYMOB_SECRET_KEY', '');
$publicKey = (string) env('PAYMOB_PUBLIC_KEY', '');
$hmacSecret = (string) env('PAYMOB_HMAC_SECRET', '');

return [
    'base_url' => rtrim((string) env('PAYMOB_BASE_URL', 'https://accept.paymob.com'), '/'),
    'secret_key' => $secretKey,
    'public_key' => $publicKey,
    'hmac_secret' => $hmacSecret,

    // Card integration ID(s) from the Paymob dashboard (Developers > Payment Integrations), comma separated.
    'integration_ids' => $integrationIds,

    // Card payment is offered at checkout only when every credential above is set.
    'enabled' => $secretKey !== '' && $publicKey !== '' && $hmacSecret !== '' && $integrationIds !== [],

    // Paymob requires an email; customers here sign in with a phone number, so use this when they have none.
    'fallback_email' => (string) env('PAYMOB_FALLBACK_EMAIL', 'customer@example.com'),

    // Unpaid card orders are cancelled (stock returned) after this many minutes.
    'unpaid_expiry_minutes' => max(15, (int) env('PAYMOB_UNPAID_EXPIRY_MINUTES', 60)),

    'timeout' => (int) env('PAYMOB_TIMEOUT', 15),
];
