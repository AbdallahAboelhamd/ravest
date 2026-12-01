<?php

use Illuminate\Support\Facades\Route;
use Modules\Engagement\Http\Controllers\ComplaintController;
use Modules\Engagement\Http\Controllers\OrderRatingController;
use Modules\Engagement\Http\Controllers\SupportTicketController;

Route::middleware('auth:sanctum')->group(function (): void {
    // Ratings — one per (order, customer, target), after delivered only.
    Route::post('orders/{order}/rate', [OrderRatingController::class, 'store'])->name('orders.ratings.store');
    Route::get('orders/{order}/ratings', [OrderRatingController::class, 'show'])->name('orders.ratings.index');

    // Order complaints (customer side; admin queue lands in Phase 5).
    Route::post('orders/{order}/complaints', [ComplaintController::class, 'store'])->name('orders.complaints.store');
    Route::get('customer/complaints', [ComplaintController::class, 'index'])->name('customer.complaints.index');
    Route::get('customer/complaints/{complaint}', [ComplaintController::class, 'show'])->name('customer.complaints.show');

    // General support.
    Route::get('customer/support/tickets', [SupportTicketController::class, 'index'])->name('customer.support.tickets.index');
    Route::post('customer/support/tickets', [SupportTicketController::class, 'store'])->name('customer.support.tickets.store');
    Route::get('customer/support/tickets/{ticket}', [SupportTicketController::class, 'show'])->name('customer.support.tickets.show');
    Route::post('customer/support/tickets/{ticket}/messages', [SupportTicketController::class, 'addMessage'])->name('customer.support.tickets.messages.store');
});
