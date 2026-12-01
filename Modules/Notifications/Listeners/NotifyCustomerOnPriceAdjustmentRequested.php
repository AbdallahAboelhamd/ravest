<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

/**
 * PriceAdjustmentRequested → notify the customer to approve/reject. Event
 * class lives in the LaundryOps module (may not exist yet); defensive read.
 */
class NotifyCustomerOnPriceAdjustmentRequested extends EventToNotification
{
    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;
        $status = $event->status ?? null;

        if ($orderId === null || ($status !== null && $status !== 'pending_customer')) {
            return;
        }

        $order = Order::query()->find($orderId);

        if ($order === null) {
            return;
        }

        $this->notifications->push(
            (int) $order->customer_id,
            'price_adjustment_requested',
            'تحديث سعر الطلب',
            'Order price update',
            "أرسلت المغسلة تحديث سعر للطلب #{$orderId} — بانتظار موافقتك.",
            "The laundry sent a price update for order #{$orderId} — awaiting your approval.",
            ['order_id' => $orderId],
        );
    }
}
