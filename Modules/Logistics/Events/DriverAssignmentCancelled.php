<?php

namespace Modules\Logistics\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DriverAssignmentCancelled implements ShouldDispatchAfterCommit
{
    public function __construct(public int $assignmentId, public int $orderId, public string $leg, public string $reason, public bool $compensable) {}
}
