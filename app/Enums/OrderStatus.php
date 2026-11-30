<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Created = 'created';
    case AwaitingLaundryAccept = 'awaiting_laundry_accept';
    case LaundryAccepted = 'laundry_accepted';
    case AwaitingPickupDriver = 'awaiting_pickup_driver';
    case PickupInTransit = 'pickup_in_transit';
    case PickedUp = 'picked_up';
    case Washing = 'washing';
    case Ironing = 'ironing';
    case Ready = 'ready';
    case AwaitingDeliveryDriver = 'awaiting_delivery_driver';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    /** States visible to the customer (excludes internal pending_payment). */
    public function isCustomerVisible(): bool
    {
        return $this !== self::PendingPayment;
    }

    /** States before pickup_in_transit where the customer may still cancel. */
    public function isCustomerCancellable(): bool
    {
        return in_array($this, [
            self::PendingPayment,
            self::Created,
            self::AwaitingLaundryAccept,
            self::LaundryAccepted,
            self::AwaitingPickupDriver,
        ], true);
    }
}
