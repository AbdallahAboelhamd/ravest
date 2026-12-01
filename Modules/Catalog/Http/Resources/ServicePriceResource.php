<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicePriceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'garment_type' => $this->whenLoaded('garmentType', fn () => $this->garmentType ? [
                'id' => $this->garmentType->id,
                'name_ar' => $this->garmentType->name_ar,
                'name_en' => $this->garmentType->name_en,
            ] : null),
            'price' => $this->price,
            'is_active' => $this->is_active,
        ];
    }
}
