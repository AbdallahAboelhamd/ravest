<?php

namespace Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class OrderCancelled implements ShouldDispatchAfterCommit
{
    public function __construct(public int $orderId, public string $fromStatus, public string $cancelledByRole, public string $reason) {}
}
