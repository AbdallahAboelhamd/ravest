<?php

namespace Modules\Identity\Console;

use App\Models\PendingRegistration;
use Illuminate\Console\Command;

class PrunePendingRegistrations extends Command
{
    protected $signature = 'identity:prune-pending-registrations';

    protected $description = 'Delete consumed pending registrations and rows expired over a day ago.';

    public function handle(): int
    {
        // Read-time expiry is already enforced in AuthController — this sweep
        // only keeps the table small.
        $deleted = PendingRegistration::query()
            ->where(fn ($query) => $query
                ->whereNotNull('consumed_at')
                ->orWhere('expires_at', '<', now()->subDay()))
            ->delete();

        $this->info("Pruned {$deleted} pending registrations.");

        return self::SUCCESS;
    }
}
