<?php

namespace Modules\Admin\Providers;

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\Console\AggregateDailyStats;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->commands([AggregateDailyStats::class]);

        // Nightly aggregate (UTC) — admin reports read daily_stats, never
        // scan raw tables.
        Schedule::command('stats:aggregate-daily')->dailyAt('01:30');
    }
}
