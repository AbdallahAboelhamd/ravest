<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\PaymentWebhookController;

// Unauthenticated by design — gateway callbacks authenticate via signature.
Route::post('/webhooks/payments/{gateway}', PaymentWebhookController::class)
    ->middleware('throttle:payment-webhook')
    ->name('webhooks.payments');
