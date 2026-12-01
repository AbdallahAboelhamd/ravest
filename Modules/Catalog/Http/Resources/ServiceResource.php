<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'unit' => $this->unit,
            'min_order_amount' => $this->min_order_amount,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'prices' => ServicePriceResource::collection($this->whenLoaded('prices')),
        ];
    }
}
