<?php

namespace Modules\Engagement\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A complaint was resolved. C owns the follow-up (refund + settlement
 * reversal) — performed synchronously inside ComplaintService::resolve,
 * this event is the audit/stats signal.
 */
class ComplaintResolved implements ShouldDispatchAfterCommit
{
    use Queueable;

    public function __construct(
        public int $complaintId,
        public int $orderId,
        public string $liability,
        public Money $refundAmount,
    ) {}
}
