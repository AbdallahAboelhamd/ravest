<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Writes a cron heartbeat every minute (scheduled). The system-health
 * endpoint reads it — if the scheduler/cron dies, every timed job
 * (OTP expiry, offer expiry, stale-order sweep, doc alerts) silently
 * stops, so staleness here means the whole platform is degrading.
 */
class SystemHeartbeat extends Command
{
    protected $signature = 'system:heartbeat';

    protected $description = 'Record the scheduler heartbeat timestamp.';

    public function handle(): int
    {
        Cache::forever('system.cron_heartbeat', now()->toIso8601String());

        return self::SUCCESS;
    }
}
