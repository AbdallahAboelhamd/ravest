<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\AdminNoteController;
use Modules\Admin\Http\Controllers\ApprovalController;
use Modules\Admin\Http\Controllers\AuditLogController;
use Modules\Admin\Http\Controllers\BroadcastController;
use Modules\Admin\Http\Controllers\ComplaintAdminController;
use Modules\Admin\Http\Controllers\ContentController;
use Modules\Admin\Http\Controllers\DataRequestController;
use Modules\Admin\Http\Controllers\DriverAdminController;
use Modules\Admin\Http\Controllers\OrderAdminController;
use Modules\Admin\Http\Controllers\PaymentAdminController;
use Modules\Admin\Http\Controllers\PayoutAdminController;
use Modules\Admin\Http\Controllers\ReportController;
use Modules\Admin\Http\Controllers\SettingAdminController;
use Modules\Admin\Http\Controllers\SupportTicketAdminController;
use Modules\Admin\Http\Controllers\SystemHealthController;
use Modules\Admin\Http\Controllers\UserAdminController;

// Public content (no auth): FAQs, current policy versions, public config.
Route::get('faqs', [ContentController::class, 'faqs'])->middleware('throttle:content-public')->name('faqs.index');
Route::get('policies', [ContentController::class, 'policies'])->middleware('throttle:content-public')->name('policies.index');
Route::get('policies/{slug}', [ContentController::class, 'policy'])->middleware('throttle:content-public')->name('policies.show');
Route::get('config', [SettingAdminController::class, 'publicConfig'])->middleware('throttle:content-public')->name('config.public');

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
    Route::middleware('can:users.force_logout')->post('admin/users/{user}/force-logout', [UserAdminController::class, 'forceLogout'])
        ->name('admin.users.force-logout');
    Route::middleware('can:users.manage')->group(function (): void {
        Route::post('admin/users/{user}/otp-unlock', [UserAdminController::class, 'unlockOtp'])
            ->name('admin.users.otp-unlock');
        Route::post('admin/users/{user}/send-password-reset', [UserAdminController::class, 'sendPasswordReset'])
            ->name('admin.users.send-password-reset');
        Route::patch('admin/users/{user}/email', [UserAdminController::class, 'changeEmail'])
            ->name('admin.users.change-email');
    });

    // Settings: view for admin staff, edit for super admin only
    // (platform.fee drives the online platform-fee part of the cash model).
    Route::middleware('can:settings.view')->get('admin/settings', [SettingAdminController::class, 'index'])
        ->name('admin.settings.index');
    Route::middleware('can:settings.edit')->patch('admin/settings/{key}', [SettingAdminController::class, 'update'])
        ->name('admin.settings.update');

    // Drivers + document review.
    Route::middleware('can:drivers.view')->group(function (): void {
        Route::get('admin/drivers', [DriverAdminController::class, 'index'])->name('admin.drivers.index');
        Route::get('admin/drivers/locations', [DriverAdminController::class, 'locations'])
            ->name('admin.drivers.locations');
        Route::get('admin/drivers/{driver}', [DriverAdminController::class, 'show'])->name('admin.drivers.show');
        Route::get('admin/drivers/{driver}/performance', [DriverAdminController::class, 'performance'])
            ->name('admin.drivers.performance');
        Route::get('admin/driver-documents/{document}/file', [DriverAdminController::class, 'documentFile'])
            ->name('admin.driver-documents.file');
    });
    Route::middleware('can:drivers.approve')->group(function (): void {
        Route::post('admin/driver-documents/{document}/approve', [DriverAdminController::class, 'approveDocument'])
            ->name('admin.driver-documents.approve');
        Route::post('admin/driver-documents/{document}/reject', [DriverAdminController::class, 'rejectDocument'])
            ->name('admin.driver-documents.reject');
    });
    Route::middleware('can:drivers.manage')->group(function (): void {
        Route::patch('admin/drivers/{driver}/status', [DriverAdminController::class, 'updateStatus'])
            ->name('admin.drivers.status');
        Route::post('admin/drivers/{driver}/force-offline', [DriverAdminController::class, 'forceOffline'])
            ->name('admin.drivers.force-offline');
    });

    // Audit log viewer.
    Route::middleware('can:audit.view')->get('admin/audit-logs', [AuditLogController::class, 'index'])
        ->name('admin.audit-logs.index');

    // Orders monitoring + admin actions.
    Route::middleware('can:orders.view')->group(function (): void {
        Route::get('admin/orders', [OrderAdminController::class, 'index'])->name('admin.orders.index');
        Route::get('admin/orders/stuck', [OrderAdminController::class, 'stuck'])->name('admin.orders.stuck');
        Route::get('admin/orders/{order}', [OrderAdminController::class, 'show'])->name('admin.orders.show');
    });
    Route::middleware('can:orders.cancel')->post('admin/orders/{order}/cancel', [OrderAdminController::class, 'cancel'])
        ->name('admin.orders.cancel');
    Route::middleware('can:orders.force_transition')->post('admin/orders/{order}/transition',
        [OrderAdminController::class, 'forceTransition'])->name('admin.orders.transition');
    Route::middleware('can:orders.refund')->post('admin/orders/{order}/refund', [OrderAdminController::class, 'refund'])
        ->name('admin.orders.refund');

    // Payments + webhook events.
    Route::middleware('can:payments.view')->group(function (): void {
        Route::get('admin/payments', [PaymentAdminController::class, 'index'])->name('admin.payments.index');
        Route::get('admin/payments/reconciliation', [PaymentAdminController::class, 'reconciliation'])
            ->name('admin.payments.reconciliation');
        Route::get('admin/payments/export', [PaymentAdminController::class, 'export'])->name('admin.payments.export');
        Route::get('admin/payments/{payment}', [PaymentAdminController::class, 'show'])->name('admin.payments.show');
        Route::get('admin/webhook-events', [PaymentAdminController::class, 'webhookEvents'])->name('admin.webhook-events.index');
    });
    Route::middleware('can:webhooks.replay')->post('admin/webhook-events/{webhookEvent}/replay',
        [PaymentAdminController::class, 'replayWebhook'])->name('admin.webhook-events.replay');

    // Payouts.
    Route::middleware('can:payouts.view')->group(function (): void {
        Route::get('admin/payouts', [PayoutAdminController::class, 'index'])->name('admin.payouts.index');
        Route::get('admin/payouts/export', [PayoutAdminController::class, 'export'])->name('admin.payouts.export');
    });
    Route::middleware('can:payouts.mark_paid')->group(function (): void {
        Route::post('admin/payouts/{payout}/mark-paid', [PayoutAdminController::class, 'markPaid'])
            ->name('admin.payouts.mark-paid');
        Route::post('admin/payouts/{payout}/mark-failed', [PayoutAdminController::class, 'markFailed'])
            ->name('admin.payouts.mark-failed');
    });

    // Support tickets queue.
    Route::middleware('can:support.manage')->group(function (): void {
        Route::get('admin/support/tickets', [SupportTicketAdminController::class, 'index'])
            ->name('admin.support.tickets.index');
        Route::get('admin/support/tickets/{ticket}', [SupportTicketAdminController::class, 'show'])
            ->name('admin.support.tickets.show');
        Route::post('admin/support/tickets/{ticket}/messages', [SupportTicketAdminController::class, 'reply'])
            ->name('admin.support.tickets.reply');
        Route::post('admin/support/tickets/{ticket}/resolve', [SupportTicketAdminController::class, 'resolve'])
            ->name('admin.support.tickets.resolve');
        Route::post('admin/support/tickets/{ticket}/close', [SupportTicketAdminController::class, 'close'])
            ->name('admin.support.tickets.close');
    });

    // Internal admin notes on orders and users.
    Route::middleware('can:orders.view')->group(function (): void {
        Route::get('admin/orders/{order}/notes', [AdminNoteController::class, 'orderIndex'])->name('admin.orders.notes.index');
        Route::post('admin/orders/{order}/notes', [AdminNoteController::class, 'orderStore'])->name('admin.orders.notes.store');
    });
    Route::middleware('can:users.view')->group(function (): void {
        Route::get('admin/users/{user}/notes', [AdminNoteController::class, 'userIndex'])->name('admin.users.notes.index');
        Route::post('admin/users/{user}/notes', [AdminNoteController::class, 'userStore'])->name('admin.users.notes.store');
    });
    Route::delete('admin/admin-notes/{note}', [AdminNoteController::class, 'destroy'])->name('admin.notes.destroy');

    // GDPR data requests (export / delete→anonymize).
    Route::middleware('can:data_requests.manage')->group(function (): void {
        Route::get('admin/data-requests', [DataRequestController::class, 'index'])->name('admin.data-requests.index');
        Route::post('admin/data-requests', [DataRequestController::class, 'store'])->name('admin.data-requests.store');
        Route::post('admin/data-requests/{dataRequest}/complete', [DataRequestController::class, 'complete'])
            ->name('admin.data-requests.complete');
        Route::post('admin/data-requests/{dataRequest}/reject', [DataRequestController::class, 'reject'])
            ->name('admin.data-requests.reject');
        Route::get('admin/data-requests/{dataRequest}/download', [DataRequestController::class, 'download'])
            ->name('admin.data-requests.download');
    });

    // Maker-checker approvals (wallet adjustments etc.).
    Route::get('admin/approvals', [ApprovalController::class, 'index'])->middleware('can:approvals.decide')
        ->name('admin.approvals.index');
    Route::post('admin/approvals', [ApprovalController::class, 'store'])->middleware('can:wallets.adjust')
        ->name('admin.approvals.store');
    Route::post('admin/approvals/{approvalRequest}/approve', [ApprovalController::class, 'approve'])
        ->middleware('can:approvals.decide')->name('admin.approvals.approve');
    Route::post('admin/approvals/{approvalRequest}/reject', [ApprovalController::class, 'reject'])
        ->middleware('can:approvals.decide')->name('admin.approvals.reject');

    // Broadcasts: targeted announcements to user audiences.
    Route::middleware('can:broadcasts.manage')->group(function (): void {
        Route::get('admin/broadcasts', [BroadcastController::class, 'index'])->name('admin.broadcasts.index');
        Route::post('admin/broadcasts', [BroadcastController::class, 'store'])->name('admin.broadcasts.store');
        Route::get('admin/broadcasts/{broadcast}', [BroadcastController::class, 'show'])->name('admin.broadcasts.show');
        Route::post('admin/broadcasts/{broadcast}/send', [BroadcastController::class, 'send'])->name('admin.broadcasts.send');
        Route::delete('admin/broadcasts/{broadcast}', [BroadcastController::class, 'destroy'])->name('admin.broadcasts.destroy');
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

    // System health + failed jobs.
    Route::middleware('can:system.health')->group(function (): void {
        Route::get('admin/system/health', [SystemHealthController::class, 'show'])->name('admin.system.health');
        Route::get('admin/system/failed-jobs', [SystemHealthController::class, 'failedJobs'])->name('admin.system.failed-jobs');
        Route::post('admin/system/failed-jobs/{id}/retry', [SystemHealthController::class, 'retryFailedJob'])
            ->name('admin.system.failed-jobs.retry');
        Route::delete('admin/system/failed-jobs/{id}', [SystemHealthController::class, 'forgetFailedJob'])
            ->name('admin.system.failed-jobs.forget');
    });

    // Reports (from daily_stats).
    Route::middleware('can:reports.view')->get('admin/reports/daily', [ReportController::class, 'daily'])
        ->name('admin.reports.daily');
});
