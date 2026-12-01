<?php

namespace Modules\Notifications\Listeners;

use Modules\Orders\Models\Order;

/**
 * Order status changed → notify the customer. The OrderStatusChanged class
 * lives in the Orders module and may not exist yet — registered via the
 * ::class constant (a plain string, safe on a missing class); payloads are
 * read defensively until the event shape is final.
 */
class NotifyCustomerOnOrderStatusChanged extends EventToNotification
{
    private const array LABELS_AR = [
        'created' => 'تم إنشاء طلبك',
        'awaiting_laundry_accept' => 'بانتظار قبول المغسلة',
        'laundry_accepted' => 'قبلت المغسلة طلبك',
        'awaiting_pickup_driver' => 'جاري تعيين مندوب للاستلام',
        'pickup_in_transit' => 'المندوب في الطريق إليك',
        'picked_up' => 'تم استلام الطلب',
        'washing' => 'قيد الغسيل',
        'ironing' => 'قيد الكوي',
        'ready' => 'طلبك جاهز',
        'awaiting_delivery_driver' => 'جاري تعيين مندوب للتوصيل',
        'out_for_delivery' => 'طلبك في الطريق إليك',
        'delivered' => 'تم تسليم طلبك',
        'cancelled' => 'تم إلغاء الطلب',
        'returned' => 'تمت إعادة الطلب',
    ];

    private const array LABELS_EN = [
        'created' => 'Order created',
        'awaiting_laundry_accept' => 'Waiting for the laundry to accept',
        'laundry_accepted' => 'The laundry accepted your order',
        'awaiting_pickup_driver' => 'Assigning a pickup driver',
        'pickup_in_transit' => 'The driver is on the way',
        'picked_up' => 'Order picked up',
        'washing' => 'Being washed',
        'ironing' => 'Being ironed',
        'ready' => 'Your order is ready',
        'awaiting_delivery_driver' => 'Assigning a delivery driver',
        'out_for_delivery' => 'Your order is out for delivery',
        'delivered' => 'Order delivered',
        'cancelled' => 'Order cancelled',
        'returned' => 'Order returned',
    ];

    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;
        $to = $event->to ?? $event->status ?? null;

        if ($orderId === null || ! is_string($to)) {
            return;
        }

        $order = Order::query()->find($orderId);

        if ($order === null) {
            return;
        }

        $this->notifications->push(
            (int) $order->customer_id,
            'order_status_changed',
            self::LABELS_AR[$to] ?? 'تحديث الطلب',
            self::LABELS_EN[$to] ?? 'Order update',
            sprintf('%s (طلب #%d).', self::LABELS_AR[$to] ?? 'تحديث حالة الطلب', $orderId),
            sprintf('%s (order #%d).', self::LABELS_EN[$to] ?? 'Order status updated', $orderId),
            ['order_id' => $orderId, 'from' => $event->from ?? null, 'to' => $to],
        );
    }
}
