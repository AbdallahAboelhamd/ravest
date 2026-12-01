<?php

namespace Modules\Logistics\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Logistics\Events\DriverAssignmentCancelled;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Orders\Events\OrderCancelled;

class CancelOrderAssignments
{
    public function handle(OrderCancelled $event): void
    {
        DB::transaction(function () use ($event): void {
            DriverJobOffer::query()->where('order_id', $event->orderId)->where('status', DriverJobOfferStatus::Sent)->update(['status' => DriverJobOfferStatus::Expired, 'responded_at' => now()]);
            $compensable = in_array($event->fromStatus, ['pickup_in_transit', 'out_for_delivery'], true);
            $assignments = DriverAssignment::query()->where('order_id', $event->orderId)->where('is_active', 1)->lockForUpdate()->get();
            foreach ($assignments as $assignment) {
                $assignment->update(['is_active' => null, 'status' => DriverAssignmentStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by_role' => $event->cancelledByRole, 'cancel_reason' => $event->reason, 'driver_compensable' => $compensable]);
                Event::dispatch(new DriverAssignmentCancelled($assignment->id, $assignment->order_id, $assignment->leg->value, $event->reason, $compensable));
            }
        });
    }
}
