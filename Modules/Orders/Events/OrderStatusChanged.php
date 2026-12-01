<?php

namespace Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class OrderStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public int $orderId, public string $from, public string $to, public string $actorRole, public ?int $actorUserId) {}
}
