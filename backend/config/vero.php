<?php

return [
    'currency' => 'EGP',
    'payment_methods' => ['cod', 'iban', 'instapay', 'wallet', 'paypal', 'stripe', 'card'],

    // No online gateway is integrated, so these can never be enabled from the admin panel.
    // ("card" is added automatically by PaymentMethod::blockedCodes() until the PAYMOB_* keys are set.)
    'disabled_payment_methods' => ['paypal'],

    // Most different lines a cart may hold (keeps sessions small; each line allows up to 50 units).
    'cart_max_lines' => (int) env('VERO_CART_MAX_LINES', 100),

    // Methods that need a transfer receipt before the order can be placed.
    'receipt_required_methods' => ['iban', 'instapay', 'wallet'],

    // Shown on /contact and by the assistant only when set (never invented).
    'contact' => [
        'phone' => env('VERO_PHONE'),
        'whatsapp' => env('VERO_WHATSAPP'),
        'email' => env('VERO_EMAIL'),
        'address' => env('VERO_ADDRESS'),
    ],

    // Delivery: fee in EGP (0 = free), optional free-delivery threshold, areas/hours shown to customers.
    'delivery' => [
        'fee' => (float) env('VERO_DELIVERY_FEE', 0),
        'free_over' => env('VERO_FREE_DELIVERY_OVER') !== null && env('VERO_FREE_DELIVERY_OVER') !== '' ? (float) env('VERO_FREE_DELIVERY_OVER') : null,
        'areas' => env('VERO_DELIVERY_AREAS'),
    ],
    'opening_hours' => env('VERO_OPENING_HOURS'),

    // Anti-bot check on public forms (honeypot + timing). Disabled in phpunit.xml.
    'human_check' => (bool) env('VERO_HUMAN_CHECK', true),

    // Optional allow-list for /admin (comma separated IPs or CIDR ranges, e.g. "203.0.113.5,10.0.0.0/24"). Empty = any IP.
    'admin_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('VERO_ADMIN_IPS', ''))))),

    // ---- Request limits (full explanation: docs/RATE-LIMITING.md) ------------------------------------------------
    // Several real people often share one public IP (mobile-carrier NAT, offices, cafes, a CDN/proxy that was not set up),
    // so the site never counts "one IP = one person". Instead:
    //   * a signed-in customer is counted per ACCOUNT,
    //   * a guest is counted per VISITOR (IP + browser + language),
    //   * all guests behind one IP share only a very high ceiling (real flood control belongs at the CDN / nginx).
    'global_rate_limit' => (int) env('VERO_RATE_LIMIT', 600),        // requests/min for one guest browser
    'user_rate_limit' => (int) env('VERO_RATE_LIMIT_USER', 1200),    // requests/min for one signed-in account
    'ip_rate_limit' => (int) env('VERO_RATE_LIMIT_IP', 6000),        // requests/min for ALL guests behind one IP (0 = off)
    'login_ip_rate_limit' => (int) env('VERO_LOGIN_IP_LIMIT', 60),   // login attempts/min per IP (the per-account limit stays 5/min)
    'register_ip_rate_limit' => (int) env('VERO_REGISTER_IP_LIMIT', 20),
    'assistant_rate_limit' => (int) env('VERO_ASSISTANT_LIMIT', 30), // chat messages/min per signed-in user or guest browser
    // IPs / CIDR ranges that are never limited by the app (monitoring, your office, the load-test machine). Also add them to
    // docker/rate-limit-allowlist.conf for nginx.
    'rate_limit_allow_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('VERO_RATE_LIMIT_ALLOW_IPS', ''))))),

    // Where uploads live. Single server: public / private (Docker volumes).
    // Several servers: s3-public / s3-private (object storage) + MEDIA_CDN_URL. See docs/STORAGE.md.
    'media_disk' => env('MEDIA_DISK', 'public'),
    'receipts_disk' => env('RECEIPTS_DISK', 'private'),

    'assistant_prompt' => resource_path('ai-prompts/vero-assistant.txt'),

    // Order state machine: current status => statuses it may move to.
    'order_transitions' => [
        'pending' => ['accepted', 'rejected', 'cancelled'],
        'accepted' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
        'completed' => [],
        'rejected' => [],
        'cancelled' => [],
    ],

    // Roles that may enter the admin area. Each route still checks a permission.
    'staff_roles' => ['staff', 'manager', 'admin'],

    'roles' => [
        'admin' => ['*'],
        'manager' => ['orders.view', 'orders.update', 'receipts.view', 'payments.verify', 'products.manage', 'categories.manage', 'banners.manage', 'complaints.manage', 'activity.view', 'reports.view', 'coupons.manage'],
        'staff' => ['orders.view', 'orders.update', 'receipts.view', 'products.manage', 'complaints.manage'],
        'customer' => [],
        // Admin-only (via '*'): payments.settings
    ],

    // ---- Email verification and codes ----------------------------------------------------------
    'verification_delivery' => env('VERO_VERIFICATION_DELIVERY', 'mail'),
    // DEV ONLY: with APP_ENV=local, any 6-digit code is accepted. Ignored in every other environment.
    'dev_any_code' => (bool) env('VERO_DEV_ANY_CODE', false),
    'email_code_minutes' => (int) env('VERO_EMAIL_CODE_MINUTES', 15),
    'email_code_max_attempts' => 5,
];
