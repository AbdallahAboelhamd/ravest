<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

class NotifyCustomerOnRefundIssued extends EventToNotification
{
    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;

        if ($orderId === null) {
            return;
        }

        $order = Order::query()->find($orderId);

        if ($order === null) {
            return;
        }

        $amount = $event->amount?->toString() ?? '';

        $this->notifications->push(
            (int) $order->customer_id,
            'refund_issued',
            'تم إصدار استرداد',
            'Refund issued',
            "تم إصدار مبلغ {$amount} ر.س مستردًا للطلب #{$orderId}.",
            "A refund of SAR {$amount} was issued for order #{$orderId}.",
            ['order_id' => $orderId, 'amount' => $amount],
        );
    }
}
