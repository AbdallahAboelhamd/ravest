<?php

namespace Modules\Logistics\Providers;

use App\Contracts\DriverEarningsCalculator;
use App\Support\SettingsRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Logistics\Console\Commands\DriverDocExpiryAlerts;
use Modules\Logistics\Console\Commands\ExpireDriverJobOffers;
use Modules\Logistics\Console\Commands\PruneDriverLocations;
use Modules\Logistics\Events\DriverAssignmentCancelled;
use Modules\Logistics\Listeners\CancelOrderAssignments;
use Modules\Logistics\Listeners\DispatchOrderLeg;
use Modules\Logistics\Listeners\RedispatchAfterDriverDecline;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Policies\DriverAssignmentPolicy;
use Modules\Logistics\Policies\DriverPolicy;
use Modules\Logistics\Services\CashDriverEarningsCalculator;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Events\OrderStatusChanged;

class LogisticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DriverEarningsCalculator::class, CashDriverEarningsCalculator::class);
        $this->commands([ExpireDriverJobOffers::class, PruneDriverLocations::class, DriverDocExpiryAlerts::class]);
    }

    public function boot(Schedule $schedule): void
    {
        SettingsRegistry::register([
            'driver.offer_expiry_minutes' => ['type' => 'number', 'min' => 1, 'max' => 60, 'unit' => 'minutes'],
            'driver.doc_expiry_warning_days' => ['type' => 'number', 'min' => 1, 'max' => 90, 'unit' => 'days'],
        ], 'logistics');
        Gate::policy(Driver::class, DriverPolicy::class);
        Gate::policy(DriverAssignment::class, DriverAssignmentPolicy::class);
        Event::listen(OrderStatusChanged::class, DispatchOrderLeg::class);
        Event::listen(OrderCancelled::class, CancelOrderAssignments::class);
        Event::listen(DriverAssignmentCancelled::class, RedispatchAfterDriverDecline::class);
        $schedule->command('logistics:expire-driver-job-offers')->everyMinute();
        $schedule->command('logistics:prune-driver-locations')->daily();
        $schedule->command('logistics:driver-doc-expiry')->dailyAt('08:00');
    }
}
