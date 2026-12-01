<?php

namespace Modules\Orders\Http\Resources;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Models\Order;

/**
 * Customer-facing live tracking payload. Driver location is exposed ONLY
 * while a leg is actively in transit (en_route/arrived) — never before
 * assignment or after completion.
 *
 * @mixin Order
 */
class OrderTrackingResource extends JsonResource
{
    /** @var array<int, OrderStatus> */
    private const TRACKABLE_STATUSES = [
        OrderStatus::PickupInTransit,
        OrderStatus::OutForDelivery,
    ];

    /** @var array<int, DriverAssignmentStatus> */
    private const LIVE_LEG_STATUSES = [
        DriverAssignmentStatus::EnRoute,
        DriverAssignmentStatus::Arrived,
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $assignment = $this->activeAssignment();

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'laundry' => $this->whenLoaded('laundry', fn () => [
                'id' => $this->laundry->id,
                'name' => $this->laundry->name_ar,
            ]),
            'is_terminal' => in_array($this->status, [OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Returned], true),
            'active_leg' => $assignment === null ? null : $this->legPayload($assignment),
            'timeline' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
        ];
    }

    private function activeAssignment(): ?DriverAssignment
    {
        return $this->assignments->first(
            fn (DriverAssignment $a) => $a->is_active
                && in_array($a->status, self::LIVE_LEG_STATUSES, true),
        );
    }

    /** @return array<string, mixed> */
    private function legPayload(DriverAssignment $assignment): array
    {
        $location = null;
        if (in_array($this->status, self::TRACKABLE_STATUSES, true)) {
            $latest = $assignment->locations->sortByDesc('recorded_at')->first();
            $location = $latest === null ? null : [
                'lat' => (float) $latest->lat,
                'lng' => (float) $latest->lng,
                'recorded_at' => $latest->recorded_at,
            ];
        }

        return [
            'leg' => $assignment->leg->value,
            'status' => $assignment->status->value,
            'driver' => $assignment->driver === null ? null : [
                'name' => $assignment->driver->user?->name,
            ],
            'location' => $location,
        ];
    }
}
