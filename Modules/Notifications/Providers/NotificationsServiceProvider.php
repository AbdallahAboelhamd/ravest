<?php

namespace Modules\Notifications\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Catalog\Events\LaundryApproved;
use Modules\Catalog\Events\LaundryRejected;
use Modules\LaundryOps\Events\PriceAdjustmentRequested;
use Modules\Logistics\Events\DriverAssigned;
use Modules\Notifications\Listeners\NotifyCustomerOnDriverAssigned;
use Modules\Notifications\Listeners\NotifyCustomerOnOrderStatusChanged;
use Modules\Notifications\Listeners\NotifyCustomerOnPaymentConfirmed;
use Modules\Notifications\Listeners\NotifyCustomerOnPaymentFailed;
use Modules\Notifications\Listeners\NotifyCustomerOnPriceAdjustmentRequested;
use Modules\Notifications\Listeners\NotifyCustomerOnRefundIssued;
use Modules\Notifications\Listeners\NotifyLaundryOwnerOnDecision;
use Modules\Notifications\Services\NotificationService;
use Modules\Orders\Events\OrderStatusChanged;

class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NotificationService::class);
    }

    public function boot(): void
    {
        // Events that exist today.
        Event::listen(PaymentConfirmed::class, NotifyCustomerOnPaymentConfirmed::class);
        Event::listen(PaymentFailed::class, NotifyCustomerOnPaymentFailed::class);
        Event::listen(RefundIssued::class, NotifyCustomerOnRefundIssued::class);
        Event::listen(LaundryApproved::class, NotifyLaundryOwnerOnDecision::class);
        Event::listen(LaundryRejected::class, NotifyLaundryOwnerOnDecision::class);

        // Contract events from A/B that do not exist yet — ::class constants
        // are plain strings at registration time, safe on missing classes;
        // the listeners no-op defensively until those modules land.
        Event::listen(OrderStatusChanged::class, NotifyCustomerOnOrderStatusChanged::class);
        Event::listen(DriverAssigned::class, NotifyCustomerOnDriverAssigned::class);
        Event::listen(PriceAdjustmentRequested::class, NotifyCustomerOnPriceAdjustmentRequested::class);
    }
}
