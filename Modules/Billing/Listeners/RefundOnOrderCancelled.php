<?php

namespace Modules\Billing\Listeners;

use App\Contracts\PaymentService;
use App\Enums\RefundReason;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Models\Order;

/**
 * Contract §6: on OrderCancelled (queued) → PaymentService::refund for the
 * platform fee when it was actually collected, plus loyalty release (deferred
 * — points are post-MVP). Read-only on orders; the refund goes through the
 * Billing-owned payment flow.
 */
class RefundOnOrderCancelled implements ShouldQueue
{
    use Queueable;

    public function __construct(private PaymentService $payments) {}

    public function handle(OrderCancelled $event): void
    {
        $order = Order::query()->find($event->orderId);

        if ($order === null
            || $order->payment_status !== OrderPaymentStatus::Paid
            || $order->platform_fee === null
            || Money::of((string) $order->platform_fee)->isZero()) {
            return;
        }

        $this->payments->refund(
            $order->id,
            Money::of((string) $order->platform_fee),
            RefundReason::OrderCancelled,
        );
    }
}
