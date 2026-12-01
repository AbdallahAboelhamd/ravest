<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverLocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['lat' => $this->lat, 'lng' => $this->lng, 'recorded_at' => $this->recorded_at];
    }
}
