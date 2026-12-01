<?php

namespace Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Platform-fee charge failed at the gateway.
 * Orders module (A) listens SYNC: charge failure -> cancelled (system).
 */
class PaymentFailed implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $paymentId,
        public int $orderId,
        public string $type,
        public string $reason,
    ) {}
}
