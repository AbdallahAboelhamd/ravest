<?php

use Illuminate\Support\Facades\Route;
use Modules\LaundryOps\Http\Controllers\LaundryOrderController;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::get('laundry/orders', [LaundryOrderController::class, 'index'])->name('laundry.orders.index');
    Route::post('laundry/orders/{order}/accept', [LaundryOrderController::class, 'accept'])->name('laundry.orders.accept');
    Route::post('laundry/orders/{order}/reject', [LaundryOrderController::class, 'reject'])->name('laundry.orders.reject');
    Route::post('laundry/orders/{order}/cycle', [LaundryOrderController::class, 'cycle'])->name('laundry.orders.cycle');
    Route::post('laundry/orders/{order}/adjustments', [LaundryOrderController::class, 'adjustPrice'])->name('laundry.orders.adjustments.store');
    Route::get('laundry/orders/{order}/adjustments', [LaundryOrderController::class, 'adjustments'])->name('laundry.orders.adjustments.index');
    Route::post('laundry/orders/{order}/receipt', [LaundryOrderController::class, 'receipt'])->name('laundry.orders.receipt');
    Route::post('laundry/assignments/{assignment}/trip-fee-paid', [LaundryOrderController::class, 'tripFeePaid'])->name('laundry.assignments.trip-fee-paid');
    Route::post('orders/{order}/adjustments/{adjustment}/approve', [LaundryOrderController::class, 'approveAdjustment'])->name('orders.adjustments.approve');
    Route::post('orders/{order}/adjustments/{adjustment}/reject', [LaundryOrderController::class, 'rejectAdjustment'])->name('orders.adjustments.reject');
});
