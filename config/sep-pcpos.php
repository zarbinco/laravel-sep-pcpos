<?php

declare(strict_types=1);

return [
    'enabled' => env('SEP_PCPOS_ENABLED', false),

    'environment' => env('SEP_PCPOS_ENVIRONMENT', 'production'),

    // The complete OAuth token endpoint; no path is appended by the package.
    'identity_url' => env('SEP_PCPOS_IDENTITY_URL'),

    'api_url' => env('SEP_PCPOS_API_URL'),

    'scope' => env('SEP_PCPOS_SCOPE'),

    'credentials' => [
        'username' => env('SEP_PCPOS_USERNAME'),
        'password' => env('SEP_PCPOS_PASSWORD'),
    ],

    'basic_auth' => [
        'username' => env('SEP_PCPOS_BASIC_AUTH_USERNAME'),
        'password' => env('SEP_PCPOS_BASIC_AUTH_PASSWORD'),
    ],

    'terminal_id' => env('SEP_PCPOS_TERMINAL_ID'),

    'protocol' => [
        // Accepted values: PurchaseId_Amont_Iban, PurchaseId_Amount_Iban, PurchaseID_Amount_Iban.
        'purchase_id_share_wire_key' => env('SEP_PCPOS_PURCHASE_ID_SHARE_WIRE_KEY'),
    ],

    'timeouts' => [
        'connect' => (float) env('SEP_PCPOS_CONNECT_TIMEOUT', 5),
        'request' => (float) env('SEP_PCPOS_REQUEST_TIMEOUT', 30),
    ],

    'tls' => [
        'verify' => env('SEP_PCPOS_TLS_VERIFY', true),
        'ca_bundle' => env('SEP_PCPOS_CA_BUNDLE'),
    ],

    'token' => [
        'cache_key' => env('SEP_PCPOS_TOKEN_CACHE_KEY', 'sep-pcpos.token'),
        'expiry_leeway' => (int) env('SEP_PCPOS_TOKEN_EXPIRY_LEEWAY', 60),
    ],

    'observability' => [
        'events' => [
            'enabled' => env('SEP_PCPOS_EVENTS_ENABLED', false),
        ],
        'logging' => [
            'enabled' => env('SEP_PCPOS_LOGGING_ENABLED', false),
            'channel' => env('SEP_PCPOS_LOG_CHANNEL'),
        ],
    ],
];
