<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | IPs or CIDR ranges of reverse proxies to trust for X-Forwarded-For
    | and related headers. Empty array = trust none (default). Example:
    |
    |   TRUSTED_PROXIES=127.0.0.1,10.0.0.0/8
    |
    */

    'proxies' => array_values(array_filter(array_map(
        'trim', explode(',', (string) env('TRUSTED_PROXIES', ''))
    ))),

];
