<?php

use App\Support\Fakes\FakeGateway;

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
    ],

];
