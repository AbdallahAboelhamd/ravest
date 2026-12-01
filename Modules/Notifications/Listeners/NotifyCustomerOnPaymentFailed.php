<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

class NotifyCustomerOnPaymentFailed extends EventToNotification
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

        $this->notifications->push(
            (int) $order->customer_id,
            'payment_failed',
            'فشل الدفع',
            'Payment failed',
            "لم نتمكن من تأكيد دفعتك للطلب #{$orderId}. حاول مرة أخرى.",
            "We could not confirm your payment for order #{$orderId}. Please try again.",
            ['order_id' => $orderId],
        );
    }
}
