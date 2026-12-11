<?php

return [
    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => 10,
        ],
        // Resend: account mails (verification codes, password reset, security notices). SMTP relay, API key as password.
        'resend' => [
            'transport' => 'smtp',
            'scheme' => env('RESEND_SCHEME', 'smtps'),
            'host' => env('RESEND_HOST', 'smtp.resend.com'),
            'port' => env('RESEND_PORT', 465),
            'username' => env('RESEND_USERNAME', 'resend'),
            'password' => env('RESEND_API_KEY'),
            'timeout' => 10,
        ],
        // Brevo: order mails (order placed, order received). SMTP relay.
        'brevo' => [
            'transport' => 'smtp',
            'scheme' => env('BREVO_SCHEME'),
            'host' => env('BREVO_HOST', 'smtp-relay.brevo.com'),
            'port' => env('BREVO_PORT', 587),
            'username' => env('BREVO_SMTP_LOGIN'),
            'password' => env('BREVO_SMTP_KEY'),
            'timeout' => 10,
        ],
        'log' => ['transport' => 'log', 'channel' => env('MAIL_LOG_CHANNEL')],
        'array' => ['transport' => 'array'],
    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'no-reply@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Vero')),
    ],
];
