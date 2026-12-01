<?php

namespace Modules\Logistics\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DriverAssigned implements ShouldDispatchAfterCommit
{
    public function __construct(public int $assignmentId, public int $orderId, public int $driverId, public string $leg, public string $assignedBy) {}
}
