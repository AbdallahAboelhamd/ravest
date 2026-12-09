<?php

use Illuminate\Support\Facades\Route;
use Modules\Logistics\Http\Controllers\DriverController;
use Modules\Logistics\Http\Controllers\DriverDocumentController;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::post('driver/onboard', [DriverController::class, 'onboard'])->name('driver.onboard');
    Route::get('driver/jobs', [DriverController::class, 'jobs'])->name('driver.jobs.index');
    Route::get('driver/assignments', [DriverController::class, 'assignments'])->name('driver.assignments.index');
    Route::get('driver/stats', [DriverController::class, 'stats'])->name('driver.stats');
    Route::patch('driver/profile', [DriverController::class, 'updateProfile'])->name('driver.profile.update');
    Route::get('driver/earnings', [DriverController::class, 'earnings'])->name('driver.earnings');
    Route::post('driver/jobs/{offer}/accept', [DriverController::class, 'acceptOffer'])->name('driver.jobs.accept');
    Route::post('driver/jobs/{offer}/reject', [DriverController::class, 'rejectOffer'])->name('driver.jobs.reject');
    Route::put('driver/availability', [DriverController::class, 'availability'])->name('driver.availability');
    Route::post('driver/location', [DriverController::class, 'location'])->middleware('throttle:driver-location')->name('driver.location');
    Route::patch('driver/assignments/{assignment}/status', [DriverController::class, 'assignmentStatus'])->name('driver.assignments.status');
    Route::post('driver/assignments/{assignment}/pickup', [DriverController::class, 'pickup'])->name('driver.assignments.pickup');
    Route::post('driver/assignments/{assignment}/handover', [DriverController::class, 'handover'])->name('driver.assignments.handover');
    Route::post('driver/assignments/{assignment}/deliver', [DriverController::class, 'deliver'])->name('driver.assignments.deliver');

    Route::get('driver/documents', [DriverDocumentController::class, 'index'])->name('driver.documents.index');
    Route::post('driver/documents', [DriverDocumentController::class, 'store'])->name('driver.documents.store');
    Route::delete('driver/documents/{document}', [DriverDocumentController::class, 'destroy'])->name('driver.documents.destroy');

    Route::post('admin/orders/{order}/reassign', [DriverController::class, 'reassign'])->name('admin.orders.reassign');
});
