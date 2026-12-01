<?php

use Illuminate\Support\Facades\Route;
use Modules\Orders\Http\Controllers\CustomerOrderController;

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('customer/orders')
    ->name('customer.orders.')
    ->group(function (): void {
        Route::post('/', [CustomerOrderController::class, 'store'])->name('store');
        Route::get('/', [CustomerOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [CustomerOrderController::class, 'show'])->name('show');
        Route::get('/{order}/tracking', [CustomerOrderController::class, 'tracking'])->name('tracking');
        Route::post('/{order}/cancel', [CustomerOrderController::class, 'cancel'])->name('cancel');
    });
