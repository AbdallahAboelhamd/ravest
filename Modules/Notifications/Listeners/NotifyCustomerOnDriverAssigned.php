<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

/**
 * DriverAssigned → notify the customer (and the laundry contact). The
 * DriverAssigned class lives in the Logistics module and may not exist yet;
 * payloads are read defensively.
 */
class NotifyCustomerOnDriverAssigned extends EventToNotification
{
    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;
        $leg = $event->leg ?? null;

        if ($orderId === null) {
            return;
        }

        $order = Order::query()->find($orderId);

        if ($order === null) {
            return;
        }

        $isPickup = $leg === 'pickup';

        $this->notifications->push(
            (int) $order->customer_id,
            'driver_assigned',
            $isPickup ? 'تم تعيين مندوب للاستلام' : 'تم تعيين مندوب للتوصيل',
            $isPickup ? 'Pickup driver assigned' : 'Delivery driver assigned',
            $isPickup
                ? "سيصلك مندوب لاستلام الطلب #{$orderId}."
                : "سيصلك مندوب لتسليم الطلب #{$orderId}.",
            $isPickup
                ? "A driver will pick up order #{$orderId}."
                : "A driver will deliver order #{$orderId}.",
            ['order_id' => $orderId, 'leg' => $leg],
        );
    }
}
