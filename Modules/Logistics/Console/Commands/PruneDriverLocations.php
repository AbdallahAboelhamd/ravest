<?php

namespace Modules\Logistics\Console\Commands;

use Illuminate\Console\Command;
use Modules\Logistics\Models\DriverLocation;

class PruneDriverLocations extends Command
{
    protected $signature = 'logistics:prune-driver-locations';

    protected $description = 'Delete driver location history older than seven days.';

    public function handle(): int
    {
        DriverLocation::query()->where('recorded_at', '<', now()->subDays(7))->delete();

        return self::SUCCESS;
    }
}
