<?php

namespace Modules\LaundryOps\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class PriceAdjustmentRequested implements ShouldDispatchAfterCommit
{
    public function __construct(public int $adjustmentId, public int $orderId, public string $oldTotal, public string $newTotal, public string $status) {}
}
