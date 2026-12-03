<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\AuditLogController;
use Modules\Admin\Http\Controllers\ComplaintAdminController;
use Modules\Admin\Http\Controllers\ContentController;
use Modules\Admin\Http\Controllers\DriverAdminController;
use Modules\Admin\Http\Controllers\OrderAdminController;
use Modules\Admin\Http\Controllers\PayoutAdminController;
use Modules\Admin\Http\Controllers\ReportController;
use Modules\Admin\Http\Controllers\SettingAdminController;
use Modules\Admin\Http\Controllers\UserAdminController;

// Public content (no auth): FAQs, current policy versions, public config.
Route::get('faqs', [ContentController::class, 'faqs'])->name('faqs.index');
Route::get('policies', [ContentController::class, 'policies'])->name('policies.index');
Route::get('policies/{slug}', [ContentController::class, 'policy'])->name('policies.show');
Route::get('config', [SettingAdminController::class, 'publicConfig'])->name('config.public');

// Signed-in customers accept the current version of a policy.
Route::middleware('auth:sanctum')->post('policies/{slug}/accept', [ContentController::class, 'acceptPolicy'])
    ->name('policies.accept');

// Admin panel — every group gated by its spatie permission.
Route::middleware('auth:sanctum')->group(function (): void {
    // Users management.
    Route::middleware('can:users.view')->group(function (): void {
        Route::get('admin/users', [UserAdminController::class, 'index'])->name('admin.users.index');
        Route::get('admin/users/{user}', [UserAdminController::class, 'show'])->name('admin.users.show');
    });
    Route::middleware('can:users.manage')->group(function (): void {
        Route::patch('admin/users/{user}', [UserAdminController::class, 'update'])->name('admin.users.update');
        Route::delete('admin/users/{user}', [UserAdminController::class, 'destroy'])->name('admin.users.destroy');
    });
    Route::middleware('can:users.suspend')->patch('admin/users/{user}/status', [UserAdminController::class, 'updateStatus'])
        ->name('admin.users.status');

    // Settings: view for admin staff, edit for super admin only
    // (platform.fee drives the online platform-fee part of the cash model).
    Route::middleware('can:settings.view')->get('admin/settings', [SettingAdminController::class, 'index'])
        ->name('admin.settings.index');
    Route::middleware('can:settings.edit')->patch('admin/settings/{key}', [SettingAdminController::class, 'update'])
        ->name('admin.settings.update');

    // Drivers + document review.
    Route::middleware('can:drivers.view')->group(function (): void {
        Route::get('admin/drivers', [DriverAdminController::class, 'index'])->name('admin.drivers.index');
        Route::get('admin/drivers/{driver}', [DriverAdminController::class, 'show'])->name('admin.drivers.show');
        Route::get('admin/driver-documents/{document}/file', [DriverAdminController::class, 'documentFile'])
            ->name('admin.driver-documents.file');
    });
    Route::middleware('can:drivers.approve')->group(function (): void {
        Route::post('admin/driver-documents/{document}/approve', [DriverAdminController::class, 'approveDocument'])
            ->name('admin.driver-documents.approve');
        Route::post('admin/driver-documents/{document}/reject', [DriverAdminController::class, 'rejectDocument'])
            ->name('admin.driver-documents.reject');
    });
    Route::middleware('can:drivers.manage')->patch('admin/drivers/{driver}/status', [DriverAdminController::class, 'updateStatus'])
        ->name('admin.drivers.status');

    // Audit log viewer.
    Route::middleware('can:audit.view')->get('admin/audit-logs', [AuditLogController::class, 'index'])
        ->name('admin.audit-logs.index');

    // Orders monitoring + admin actions.
    Route::middleware('can:orders.view')->group(function (): void {
        Route::get('admin/orders', [OrderAdminController::class, 'index'])->name('admin.orders.index');
        Route::get('admin/orders/{order}', [OrderAdminController::class, 'show'])->name('admin.orders.show');
    });
    Route::middleware('can:orders.cancel')->post('admin/orders/{order}/cancel', [OrderAdminController::class, 'cancel'])
        ->name('admin.orders.cancel');
    Route::middleware('can:orders.refund')->post('admin/orders/{order}/refund', [OrderAdminController::class, 'refund'])
        ->name('admin.orders.refund');

    // Payouts.
    Route::middleware('can:payouts.view')->get('admin/payouts', [PayoutAdminController::class, 'index'])
        ->name('admin.payouts.index');
    Route::middleware('can:payouts.mark_paid')->group(function (): void {
        Route::post('admin/payouts/{payout}/mark-paid', [PayoutAdminController::class, 'markPaid'])
            ->name('admin.payouts.mark-paid');
        Route::post('admin/payouts/{payout}/mark-failed', [PayoutAdminController::class, 'markFailed'])
            ->name('admin.payouts.mark-failed');
    });

    // Complaints queue.
    Route::middleware('can:complaints.view')->get('admin/complaints', [ComplaintAdminController::class, 'index'])
        ->name('admin.complaints.index');
    Route::middleware('can:complaints.manage')->group(function (): void {
        Route::patch('admin/complaints/{complaint}/resolve', [ComplaintAdminController::class, 'resolve'])
            ->name('admin.complaints.resolve');
        Route::patch('admin/complaints/{complaint}/reject', [ComplaintAdminController::class, 'reject'])
            ->name('admin.complaints.reject');
    });

    // Reports (from daily_stats).
    Route::middleware('can:reports.view')->get('admin/reports/daily', [ReportController::class, 'daily'])
        ->name('admin.reports.daily');
});
