<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\PaymentWebhookController;

// Unauthenticated by design — gateway callbacks authenticate via signature.
Route::post('/webhooks/payments/{gateway}', PaymentWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.payments');
