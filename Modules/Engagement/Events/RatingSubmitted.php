<?php

namespace Modules\Engagement\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A customer rated an order target (laundry or driver). A (laundries.
 * rating_avg) and B (drivers.rating_avg) listen — this module never writes
 * those tables.
 */
class RatingSubmitted implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $ratingId,
        public int $orderId,
        public string $targetType,
        public int $targetId,
        public int $score,
    ) {}
}
