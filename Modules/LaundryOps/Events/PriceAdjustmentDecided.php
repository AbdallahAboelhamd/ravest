<?php

namespace Modules\LaundryOps\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class PriceAdjustmentDecided implements ShouldDispatchAfterCommit
{
    public function __construct(public int $adjustmentId, public int $orderId, public string $status, public string $delta) {}
}
