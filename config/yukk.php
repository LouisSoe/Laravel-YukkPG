<?php

return [
    /*
    |--------------------------------------------------------------------------
    | YUKK Payment Gateway Configuration
    |--------------------------------------------------------------------------
    */
    'environment' => env('YUKK_ENVIRONMENT', 'sandbox'),

    'base_url' => [
        'sandbox'    => 'https://dev.api.yukkpay.com',
        'production' => 'https://api.yukkpay.com',
    ],

    'web_url' => [
        'sandbox'    => 'https://dev.web.yukkpay.com',
        'production' => 'https://web.yukkpay.com',
    ],

    'client_id'     => env('YUKK_CLIENT_ID', 'bdd79914-832e-3fd5-9bac-11be9d90aa92'),
    'client_secret' => env('YUKK_CLIENT_SECRET', 'CxZ4PNfYPRDT3efwX2ErbWvnGiqGu28WSSvdHo5r'),
    'private_key'   => env('YUKK_PRIVATE_KEY', ''),
    'mid'           => env('YUKK_MID', 'PG Sandbox 49197'),
    'scope'         => 'yukk.payment-gateway',

    'timeout' => [
        'ovo'         => 60,
        'credit_card' => 330,
        'va'          => 86400,
        'qris'        => 600,
    ],

    'session_timeout' => 1800,

    'notification_url' => env('YUKK_NOTIFICATION_URL', env('APP_URL') . '/payment/webhook'),
    'callback_url'     => env('YUKK_CALLBACK_URL', env('APP_URL') . '/payment/callback'),
];
