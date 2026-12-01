<?php

use Illuminate\Support\Facades\Route;
use Modules\Orders\Http\Controllers\CustomerOrderController;

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('customer/orders')
    ->name('customer.orders.')
    ->group(function (): void {
        Route::post('/', [CustomerOrderController::class, 'store'])->name('store');
    });
