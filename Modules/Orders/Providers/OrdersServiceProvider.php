<?php

namespace Modules\Orders\Providers;

use App\Contracts\OrderStateMachine;
use App\Support\SettingsRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\LaundryOps\Events\PriceAdjustmentDecided;
use Modules\Orders\Console\Commands\ExpireStaleOrders;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Listeners\ApplyPriceAdjustmentDecision;
use Modules\Orders\Listeners\PaymentConfirmedListener;
use Modules\Orders\Listeners\PaymentFailedListener;
use Modules\Orders\Listeners\RefundIssuedListener;
use Modules\Orders\Listeners\ReleaseOfferOnOrderCancelled;
use Modules\Orders\Models\Order;
use Modules\Orders\Policies\OrderPolicy;
use Modules\Orders\Services\OrderStateMachineService;

class OrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderStateMachine::class, OrderStateMachineService::class);
        $this->commands([ExpireStaleOrders::class]);
    }

    public function boot(Schedule $schedule): void
    {
        SettingsRegistry::register([
            'orders.stuck_driver_wait_minutes' => ['type' => 'number', 'min' => 1, 'max' => 720, 'unit' => 'minutes'],
            'orders.stuck_ready_wait_minutes' => ['type' => 'number', 'min' => 1, 'max' => 720, 'unit' => 'minutes'],
            'orders.stuck_out_for_delivery_minutes' => ['type' => 'number', 'min' => 1, 'max' => 1440, 'unit' => 'minutes'],
            'orders.stuck_adjustment_hours' => ['type' => 'number', 'min' => 1, 'max' => 168, 'unit' => 'hours'],
        ], 'orders');

        Gate::policy(Order::class, OrderPolicy::class);
        Event::listen(PaymentConfirmed::class, PaymentConfirmedListener::class);
        Event::listen(PaymentFailed::class, PaymentFailedListener::class);
        Event::listen(RefundIssued::class, RefundIssuedListener::class);
        Event::listen(OrderCancelled::class, ReleaseOfferOnOrderCancelled::class);
        Event::listen(PriceAdjustmentDecided::class, ApplyPriceAdjustmentDecision::class);

        $schedule->command('orders:expire-stale')->everyMinute();
    }
}
