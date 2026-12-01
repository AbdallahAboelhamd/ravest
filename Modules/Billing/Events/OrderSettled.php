<?php

namespace Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * An order's cash-flow settlement record was created (platform fee credited
 * to the platform wallet). C (Admin/stats) listens.
 */
class OrderSettled implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $orderId,
        public int $settlementId,
    ) {}
}
