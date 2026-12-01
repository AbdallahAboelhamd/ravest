<?php

namespace Modules\Billing\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Platform-fee refund issued (full or partial — e.g. cancel before driver
 * pickup). Orders module (A) listens SYNC and updates orders.payment_status.
 */
class RefundIssued implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $paymentId,
        public int $orderId,
        public Money $amount,
    ) {}
}
