<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing
    |--------------------------------------------------------------------------
    |
    | The API is consumed by the mobile app via Bearer tokens — browsers are
    | not a supported client, so the default is NO cross-origin access.
    | Set CORS_ALLOWED_ORIGINS (comma-separated) only if a browser client
    | is ever added. Never combine '*' origins with supports_credentials.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
