<?php

namespace Modules\Billing\Services;

use App\Contracts\ChargeRequest;
use App\Contracts\PaymentGateway;
use App\Contracts\PaymentIntent;
use App\Contracts\PaymentService as PaymentServiceContract;
use App\Enums\RefundReason;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Jobs\ProcessRefundJob;
use Modules\Billing\Models\Payment;
use Modules\Orders\Models\Order;
use RuntimeException;

/**
 * Cash model v0.2 (module-contracts.md §0.2): this service charges the
 * PLATFORM FEE ONLY. The order's cash amount (laundry price + trip fees) is
 * physical cash and never flows through here. Price differences after
 * weighing are cash between customer and laundry — no adjustment charges.
 */
class PaymentService implements PaymentServiceContract
{
    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    public function initiateCharge(int $orderId): PaymentIntent
    {
        return DB::transaction(function () use ($orderId): PaymentIntent {
            /** @var Order|null $order */
            $order = Order::query()->lockForUpdate()->find($orderId);

            if ($order === null) {
                throw new RuntimeException("Order [{$orderId}] not found.");
            }

            if ($order->platform_fee === null || (float) $order->platform_fee <= 0) {
                throw new RuntimeException("Order [{$orderId}] has no platform fee to charge.");
            }

            // Idempotent: reuse an in-flight or paid charge instead of double-charging.
            $existing = Payment::query()
                ->where('order_id', $orderId)
                ->where('type', PaymentType::Charge)
                ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Paid])
                ->first();

            if ($existing !== null) {
                return new PaymentIntent(
                    paymentId: $existing->id,
                    checkoutUrl: (string) ($existing->metadata['checkout_url'] ?? ''),
                    gatewayRef: $existing->gateway_ref,
                );
            }

            $amount = Money::of((string) $order->platform_fee);

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'user_id' => $order->customer_id,
                'type' => PaymentType::Charge->value,
                'gateway' => $this->gateway->name(),
                'amount' => $amount->toString(),
                'currency' => Money::CURRENCY,
                'status' => PaymentStatus::Pending->value,
            ]);

            $charge = $this->gateway->createCharge(new ChargeRequest(
                paymentId: $payment->id,
                amount: $amount,
                description: "RAVEST platform fee — order {$order->order_number}",
                metadata: ['order_id' => $order->id],
            ));

            // Async gateways (e.g. Tap hosted checkout) return 'pending' —
            // the payment stays Pending until the webhook confirms it.
            $paid = $charge->status === 'paid';
            $pending = $charge->status === 'pending';

            $payment->update([
                'gateway_ref' => $charge->gatewayRef,
                'status' => $paid ? PaymentStatus::Paid->value : ($pending ? PaymentStatus::Pending->value : PaymentStatus::Failed->value),
                'paid_at' => $paid ? now() : null,
                'failure_reason' => $pending ? null : $charge->failureReason,
                'metadata' => array_filter(['checkout_url' => $charge->checkoutUrl]),
            ]);

            if ($paid) {
                Event::dispatch(new PaymentConfirmed($payment->id, $order->id, PaymentType::Charge->value, $amount));
            } elseif (! $pending) {
                Event::dispatch(new PaymentFailed($payment->id, $order->id, PaymentType::Charge->value, (string) $charge->failureReason));
            }

            return new PaymentIntent(
                paymentId: $payment->id,
                checkoutUrl: (string) ($charge->checkoutUrl ?? ''),
                gatewayRef: $charge->gatewayRef,
            );
        });
    }

    public function refund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId = null): void
    {
        // Contract §5.2: refunds run via a queued job; the result arrives as
        // RefundIssued (dispatched by the job after commit).
        ProcessRefundJob::dispatch($orderId, $amount, $reason, $complaintId);
    }

    /**
     * Job body (called from ProcessRefundJob): executes the gateway refund and
     * records it. Idempotent against the parent's cumulative refunded_amount.
     */
    public function executeRefund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId): Payment
    {
        return DB::transaction(function () use ($orderId, $amount, $reason, $complaintId): Payment {
            /** @var Payment|null $parent */
            $parent = Payment::query()
                ->where('order_id', $orderId)
                ->where('type', PaymentType::Charge)
                ->where('status', PaymentStatus::Paid)
                ->lockForUpdate()
                ->orderByDesc('paid_at')
                ->first();

            if ($parent === null) {
                throw new RuntimeException("No paid platform-fee charge found for order [{$orderId}] — nothing to refund.");
            }

            $alreadyRefunded = Money::of((string) ($parent->refunded_amount ?? '0'));
            $remaining = Money::of((string) $parent->amount)->sub($alreadyRefunded);

            if ($amount->greaterThan($remaining)) {
                throw new RuntimeException(
                    "Refund {$amount->toString()} exceeds refundable platform fee {$remaining->toString()} for order [{$orderId}]."
                );
            }

            $refund = $this->gateway->refund($parent->gateway_ref, $amount);

            if ($refund->status !== 'refunded') {
                throw new RuntimeException("Gateway refund failed for order [{$orderId}]: status {$refund->status}.");
            }

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => $orderId,
                'user_id' => $parent->user_id,
                'type' => PaymentType::Refund->value,
                'gateway' => $this->gateway->name(),
                'gateway_ref' => $refund->gatewayRef,
                'parent_payment_id' => $parent->id,
                'amount' => $amount->toString(),
                'currency' => Money::CURRENCY,
                'status' => PaymentStatus::Paid->value,
                'refunded_at' => now(),
                'metadata' => array_filter([
                    'reason' => $reason->value,
                    'complaint_id' => $complaintId,
                ]),
            ]);

            $parent->update([
                'refunded_amount' => $alreadyRefunded->add($amount)->toString(),
                'refunded_at' => now(),
            ]);

            Event::dispatch(new RefundIssued($payment->id, $orderId, $amount));

            return $payment;
        });
    }
}
