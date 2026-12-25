<?php

return [
    'enabled' => env('WORKSPACE_PAYDUNYA_ENABLED', false),
    'mode' => env('WORKSPACE_PAYDUNYA_MODE', 'sandbox'),
    'currency' => env('WORKSPACE_PAYDUNYA_CURRENCY'),
    'store_name' => env('WORKSPACE_PAYDUNYA_STORE_NAME', 'Elcomware'),
    'return_url' => env('WORKSPACE_PAYDUNYA_RETURN_URL'),
    'cancel_url' => env('WORKSPACE_PAYDUNYA_CANCEL_URL'),
    'callback_url' => env('WORKSPACE_PAYDUNYA_CALLBACK_URL'),
    'sandbox' => [
        'merchant_id' => env('WORKSPACE_PAYDUNYA_SANDBOX_MERCHANT_ID'),
        'master_key' => env('WORKSPACE_PAYDUNYA_SANDBOX_MASTER_KEY'),
        'private_key' => env('WORKSPACE_PAYDUNYA_SANDBOX_PRIVATE_KEY'),
        'token' => env('WORKSPACE_PAYDUNYA_SANDBOX_TOKEN'),
    ],
    'live' => [
        'merchant_id' => env('WORKSPACE_PAYDUNYA_LIVE_MERCHANT_ID'),
        'master_key' => env('WORKSPACE_PAYDUNYA_LIVE_MASTER_KEY'),
        'private_key' => env('WORKSPACE_PAYDUNYA_LIVE_PRIVATE_KEY'),
        'token' => env('WORKSPACE_PAYDUNYA_LIVE_TOKEN'),
    ],
];
