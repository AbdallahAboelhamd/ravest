<?php

namespace Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class OrderCompleted implements ShouldDispatchAfterCommit
{
    public function __construct(public int $orderId) {}
}
