<?php

namespace Modules\Logistics\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DriverLegCompleted implements ShouldDispatchAfterCommit
{
    public function __construct(public int $assignmentId, public int $orderId, public int $driverId, public string $leg, public Money $earnedAmount) {}
}
