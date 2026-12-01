<?php

namespace Modules\Orders\Listeners;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Models\Payment;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Models\Order;

class RefundIssuedListener
{
    public function handle(RefundIssued $event): void
    {
        DB::transaction(function () use ($event): void {
            $order = Order::query()->lockForUpdate()->find($event->orderId);
            if ($order === null || $order->payment_status === OrderPaymentStatus::Refunded) {
                return;
            }

            $refunds = Payment::query()->where('order_id', $order->id)
                ->where('type', PaymentType::Refund)->where('status', PaymentStatus::Paid)->get(['amount']);
            $refunded = Money::zero();
            foreach ($refunds as $refund) {
                $refunded = $refunded->add(Money::of((string) $refund->amount));
            }
            if ($refunded->equals(Money::of((string) $order->platform_fee)) || $refunded->greaterThan(Money::of((string) $order->platform_fee))) {
                $order->payment_status = OrderPaymentStatus::Refunded;
                $order->save();
            }
        });
    }
}
