<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LaundryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug' => $this->slug,
            'logo' => $this->logo,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_line' => $this->address_line,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'working_hours' => $this->working_hours,
            'is_open' => $this->is_open,
            'status' => $this->status,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'distance_km' => $this->when(isset($this->distance_km), fn () => round((float) $this->distance_km, 2)),
            'is_favorite' => $this->when($request->user() !== null, fn () => $this->isFavoriteBy($request->user()->id)),
            'services' => ServiceResource::collection($this->whenLoaded('services')),
            'extras' => LaundryExtraResource::collection($this->whenLoaded('extras')),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'service_zones' => ServiceZoneResource::collection($this->whenLoaded('serviceZones')),
        ];
    }
}
