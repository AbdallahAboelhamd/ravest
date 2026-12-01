<?php

namespace Modules\Logistics\Listeners;

use App\Enums\AssignmentLeg;
use Modules\Logistics\Events\DriverAssignmentCancelled;
use Modules\Logistics\Services\DispatchService;
use Modules\Orders\Models\Order;

class RedispatchAfterDriverDecline
{
    public function __construct(private readonly DispatchService $dispatch) {}

    public function handle(DriverAssignmentCancelled $event): void
    {
        if (! in_array($event->reason, ['driver_rejected', 'driver_no_show'], true)) {
            return;
        }

        $order = Order::query()->find($event->orderId);
        if ($order !== null) {
            $this->dispatch->dispatch($order, AssignmentLeg::from($event->leg));
        }
    }
}
