<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceZoneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'city' => $this->city,
            'district' => $this->district,
            'center_lat' => $this->center_lat,
            'center_lng' => $this->center_lng,
            'radius_km' => $this->radius_km,
            'pickup_fee' => $this->pickup_fee,
            'delivery_fee' => $this->delivery_fee,
            'polygon' => $this->polygon,
            'is_active' => $this->is_active,
            'extra_fee' => $this->when(isset($this->pivot), fn () => $this->pivot->extra_fee),
        ];
    }
}
