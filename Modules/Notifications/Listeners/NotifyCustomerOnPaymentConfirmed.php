<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

/**
 * Payment confirmed → notify the customer (charge or refund-charge path).
 */
class NotifyCustomerOnPaymentConfirmed extends EventToNotification
{
    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;
        $type = $event->type ?? 'charge';

        if ($orderId === null || $type !== 'charge') {
            return;
        }

        $order = Order::query()->find($orderId);

        if ($order === null) {
            return;
        }

        $amount = $event->amount?->toString() ?? '';

        $this->notifications->push(
            (int) $order->customer_id,
            'payment_confirmed',
            'تم تأكيد الدفع',
            'Payment confirmed',
            "تم استلام دفعتك بنجاح للطلب #{$orderId}.",
            "Your payment for order #{$orderId} was received.",
            ['order_id' => $orderId, 'amount' => $amount],
        );
    }
}
