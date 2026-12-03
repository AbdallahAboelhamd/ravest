<?php

namespace Modules\Admin\Providers;

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\Console\AggregateDailyStats;
use Modules\Admin\Console\SystemHeartbeat;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->commands([AggregateDailyStats::class, SystemHeartbeat::class]);

        // Nightly aggregate (UTC) — admin reports read daily_stats, never
        // scan raw tables.
        Schedule::command('stats:aggregate-daily')->dailyAt('01:30');
        // Scheduler heartbeat — the health endpoint alarms when this goes stale.
        Schedule::command('system:heartbeat')->everyMinute();
    }
}
