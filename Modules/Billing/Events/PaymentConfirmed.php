<?php

namespace Modules\Billing\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Platform-fee charge confirmed by the gateway (webhook or sync charge).
 * Orders module (A) listens SYNC: pending_payment -> created -> awaiting_laundry_accept.
 */
class PaymentConfirmed implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $paymentId,
        public int $orderId,
        public string $type,
        public Money $amount,
    ) {}
}
