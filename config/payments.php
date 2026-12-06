<?php

use App\Support\Fakes\FakeGateway;
use Modules\Billing\Gateways\TapGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway
    |--------------------------------------------------------------------------
    |
    | Active gateway used by the Billing module (Modules\Billing). The real PSP
    | is not chosen yet (Apple Pay via PSP — see module-contracts.md §5.3), so
    | the fake gateway is the default. Switching gateways = add an entry to the
    | map below + set PAYMENT_GATEWAY in .env. Gateway credentials live in
    | .env ONLY — never in settings or code.
    |
    */

    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    'gateways' => [
        'fake' => FakeGateway::class,
        'tap' => TapGateway::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tap Payments
    |--------------------------------------------------------------------------
    |
    | Hosted-checkout charges (source.id = src_all → mada, cards, Apple Pay,
    | STC Pay) confirmed via the post.url webhook. Credentials live in .env
    | ONLY — TAP_SECRET_KEY is the sk_test_/sk_live_ API key.
    |
    */

    'tap' => [
        'secret_key' => env('TAP_SECRET_KEY'),
        'api_url' => env('TAP_API_URL', 'https://api.tap.company/v2'),
        'redirect_url' => env('TAP_REDIRECT_URL'),
        'country_code' => (int) env('TAP_COUNTRY_CODE', 966),
    ],

];
