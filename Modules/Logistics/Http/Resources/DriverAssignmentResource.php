<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'driver_id' => $this->driver_id,
            'leg' => $this->leg->value,
            'status' => $this->status->value,
            'trip_fee_snapshot' => $this->trip_fee_snapshot,
            'trip_fee_paid_at' => $this->trip_fee_paid_at,
            'trip_fee_confirmed_at' => $this->trip_fee_confirmed_at,
            'distance_km' => $this->distance_km,
            'distance_source' => $this->distance_source,
        ];
    }
}
