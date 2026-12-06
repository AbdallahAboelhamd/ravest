<?php

namespace Modules\Logistics\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Modules\Logistics\Models\DriverLocation;

class PruneDriverLocations extends Command
{
    protected $signature = 'logistics:prune-driver-locations';

    protected $description = 'Delete driver location history older than seven days.';

    public function handle(): int
    {
        $cutoff = now()->subDays(7);

        // Chunked so a large backlog never holds one long write lock, and so
        // the sweep stays memory-flat as the table grows.
        DriverLocation::query()
            ->where('recorded_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(1000, function (Collection $locations): void {
                DriverLocation::query()->whereKey($locations->modelKeys())->delete();
            });

        return self::SUCCESS;
    }
}
