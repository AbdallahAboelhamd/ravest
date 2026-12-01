<?php

namespace Modules\Logistics\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DriverJobOffered implements ShouldDispatchAfterCommit
{
    public function __construct(public int $offerId, public int $orderId, public int $driverId, public string $leg, public string $expiresAt) {}
}
