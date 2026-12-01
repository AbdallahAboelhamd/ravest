<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationController;

Route::middleware('auth:sanctum')->prefix('customer')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])->name('customer.notifications.index');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('customer.notifications.read');
});
