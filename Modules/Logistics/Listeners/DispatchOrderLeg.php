<?php

namespace Modules\Logistics\Listeners;

use App\Enums\AssignmentLeg;
use Modules\Logistics\Services\DispatchService;
use Modules\Orders\Events\OrderStatusChanged;
use Modules\Orders\Models\Order;

class DispatchOrderLeg
{
    public function __construct(private readonly DispatchService $dispatch) {}

    public function handle(OrderStatusChanged $event): void
    {
        $leg = match ($event->to) {
            'awaiting_pickup_driver' => AssignmentLeg::Pickup,
            'awaiting_delivery_driver' => AssignmentLeg::Delivery,
            default => null,
        };
        if ($leg !== null) {
            $this->dispatch->dispatch(Order::query()->findOrFail($event->orderId), $leg);
        }
    }
}
