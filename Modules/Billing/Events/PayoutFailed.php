<?php

namespace Modules\Billing\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** A payout failed — the held amount was returned to available_balance. */
class PayoutFailed implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $payoutId,
        public int $walletId,
        public Money $amount,
        public string $reason,
    ) {}
}
