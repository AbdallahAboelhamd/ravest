<?php

namespace Modules\Billing\Jobs;

use App\Enums\RefundReason;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Billing\Services\PaymentService;
use Throwable;

/**
 * Queued platform-fee refund (module-contracts.md §5.2). The result is
 * announced via RefundIssued, dispatched after commit by the service.
 */
class ProcessRefundJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $orderId,
        public readonly Money $amount,
        public readonly RefundReason $reason,
        public readonly ?int $complaintId,
    ) {}

    public function handle(PaymentService $service): void
    {
        $service->executeRefund($this->orderId, $this->amount, $this->reason, $this->complaintId);
    }

    public function failed(Throwable $e): void
    {
        // Refund failures must surface: log for the admin queue. The caller
        // (cancel/complaint flow) can retry via a new refund call.
        logger()->error('Platform-fee refund failed', [
            'order_id' => $this->orderId,
            'amount' => $this->amount->toString(),
            'reason' => $this->reason->value,
            'complaint_id' => $this->complaintId,
            'error' => $e->getMessage(),
        ]);
    }
}
