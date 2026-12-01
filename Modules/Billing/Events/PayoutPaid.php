<?php

namespace Modules\Billing\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** A payout was marked paid (reference recorded). */
class PayoutPaid implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $payoutId,
        public int $walletId,
        public Money $amount,
        public string $reference,
    ) {}
}
