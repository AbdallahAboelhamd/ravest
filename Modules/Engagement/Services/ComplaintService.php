<?php

namespace Modules\Engagement\Services;

use App\Contracts\SettlementService;
use App\Enums\RefundReason;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\PaymentService;
use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Engagement\Events\ComplaintResolved;
use Modules\Engagement\Models\Complaint;
use Modules\Orders\Models\Order;
use RuntimeException;

/**
 * Complaint lifecycle. The resolution chain runs synchronously and
 * atomically: resolve → gateway refund (payment recorded, id linked on the
 * complaint) → SettlementService::reverse claws the platform fee back out
 * of the platform wallet (AGENT_MISTRAL.md Phase 4: complaints → refund →
 * reverse, never mutate settled rows).
 */
class ComplaintService
{
    public function __construct(
        private PaymentService $payments,
        private SettlementService $settlements,
    ) {}

    public function open(int $orderId, int $userId, string $category, string $description, array $attachments = []): Complaint
    {
        return DB::transaction(function () use ($orderId, $userId, $category, $description, $attachments): Complaint {
            // Lock the order row so two concurrent submissions serialize here
            // instead of both passing the open-complaint check.
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ((int) $order->customer_id !== $userId) {
                throw new RuntimeException('You can only complain about your own orders.');
            }

            $alreadyOpen = Complaint::query()
                ->where('order_id', $orderId)
                ->where('category', $category)
                ->whereIn('status', [ComplaintStatus::Pending, ComplaintStatus::Investigating])
                ->exists();

            abort_if($alreadyOpen, 409, 'An open complaint already exists for this order and category.');

            return Complaint::query()->create([
                'user_id' => $userId,
                'order_id' => $orderId,
                'category' => $category,
                'description' => $description,
                'attachments' => $attachments,
                'status' => ComplaintStatus::Pending,
            ]);
        });
    }

    /**
     * Resolve with an optional refund. $refundAmount > 0 triggers the
     * refund (gateway + payment row) and the platform-fee clawback. A
     * complaint can only be resolved once.
     */
    public function resolve(int $complaintId, string $resolution, string $liability, Money $refundAmount, int $resolvedBy): Complaint
    {
        return DB::transaction(function () use ($complaintId, $resolution, $liability, $refundAmount, $resolvedBy) {
            $complaint = Complaint::query()->whereKey($complaintId)->lockForUpdate()->firstOrFail();

            if (! in_array($complaint->status, [ComplaintStatus::Pending, ComplaintStatus::Investigating], true)) {
                throw new RuntimeException("Complaint [{$complaintId}] is already {$complaint->status->value}.");
            }

            $refundPaymentId = null;

            if (! $refundAmount->isZero() && ! $refundAmount->isNegative()) {
                // Same owning agent's service — called synchronously (not the
                // queued contract method) because the complaint must link the
                // refund payment id and reverse inside this transaction.
                $refundPayment = $this->payments->executeRefund(
                    $complaint->order_id,
                    $refundAmount,
                    RefundReason::Complaint,
                    $complaint->id,
                );
                $refundPaymentId = $refundPayment->id;

                $this->settlements->reverse($complaint->order_id, 'complaint refund', $refundAmount);
            }

            $complaint->status = ComplaintStatus::Resolved;
            $complaint->resolution = $resolution;
            $complaint->liability = $liability;
            $complaint->refund_payment_id = $refundPaymentId;
            $complaint->resolved_at = now();
            $complaint->resolved_by = $resolvedBy;
            $complaint->save();

            Audit::record('complaint.resolved', $complaint, old: ['status' => $complaint->getOriginal('status')], new: [
                'liability' => $liability,
                'refund_payment_id' => $refundPaymentId,
            ]);

            event(new ComplaintResolved($complaint->id, $complaint->order_id, $liability, $refundAmount));

            return $complaint;
        });
    }

    public function reject(int $complaintId, string $resolution, int $resolvedBy): Complaint
    {
        return DB::transaction(function () use ($complaintId, $resolution, $resolvedBy) {
            $complaint = Complaint::query()->whereKey($complaintId)->lockForUpdate()->firstOrFail();

            if (! in_array($complaint->status, [ComplaintStatus::Pending, ComplaintStatus::Investigating], true)) {
                throw new RuntimeException("Complaint [{$complaintId}] is already {$complaint->status->value}.");
            }

            $complaint->status = ComplaintStatus::Rejected;
            $complaint->resolution = $resolution;
            $complaint->resolved_at = now();
            $complaint->resolved_by = $resolvedBy;
            $complaint->save();

            Audit::record('complaint.rejected', $complaint);

            return $complaint;
        });
    }

    /**
     * The refund payment linked to a complaint, if any (payments are C's
     * own table; refunds carry complaint_id in metadata).
     */
    public function refundPaymentFor(Complaint $complaint): ?Payment
    {
        if ($complaint->refund_payment_id === null) {
            return null;
        }

        return Payment::query()
            ->where('id', $complaint->refund_payment_id)
            ->where('type', PaymentType::Refund)
            ->first();
    }
}
