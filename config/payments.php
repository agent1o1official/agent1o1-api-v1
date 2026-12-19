<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | Prices are charged in this one currency, whichever gateway the customer
    | picks.
    |
    */

    'currency' => strtolower((string) env('BILLING_CURRENCY', 'usd')),

    /*
    |--------------------------------------------------------------------------
    | Default Gateway
    |--------------------------------------------------------------------------
    |
    | The gateway offered first when a customer hasn't picked one; any enabled
    | gateway can be chosen.
    |
    */

    'default_gateway' => env('BILLING_DEFAULT_GATEWAY', 'stripe'),

    /*
    |--------------------------------------------------------------------------
    | Gateways
    |--------------------------------------------------------------------------
    |
    | `enabled` lets a gateway take new payments. A gateway with keys keeps
    | serving the subscriptions and webhooks of customers already on it, even
    | while switched off. Razorpay subscriptions need a finite number of
    | cycles (`total_count`); after the last one the customer renews.
    |
    */

    'gateways' => [
        'stripe' => [
            'enabled' => (bool) env('STRIPE_ENABLED', true),
            'key' => env('STRIPE_KEY'),
            'secret' => env('STRIPE_SECRET'),
            'api_version' => (string) env('STRIPE_API_VERSION', ''),
            'webhook' => [
                'secret' => env('STRIPE_WEBHOOK_SECRET'),
                'tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
            ],
        ],

        'razorpay' => [
            'enabled' => (bool) env('RAZORPAY_ENABLED', false),
            'key_id' => env('RAZORPAY_KEY_ID'),
            'key_secret' => env('RAZORPAY_KEY_SECRET'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
            'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
            'timeout' => (int) env('RAZORPAY_TIMEOUT', 20),
            'total_count' => [
                'monthly' => (int) env('RAZORPAY_TOTAL_COUNT_MONTHLY', 120),
                'quarterly' => (int) env('RAZORPAY_TOTAL_COUNT_QUARTERLY', 40),
                'yearly' => (int) env('RAZORPAY_TOTAL_COUNT_YEARLY', 10),
            ],
            'checkout' => [
                'name' => env('RAZORPAY_CHECKOUT_NAME', env('APP_NAME', 'Agent1o1')),
                'theme_color' => env('RAZORPAY_CHECKOUT_THEME_COLOR'),
            ],
        ],
    ],

];
