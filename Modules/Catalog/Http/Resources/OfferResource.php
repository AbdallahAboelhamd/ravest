<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'discount_type' => $this->discount_type,
            'value' => $this->value,
            'code' => $this->code,
            'starts_at' => $this->starts_at?->copy()->setTimezone('Asia/Riyadh')->toIso8601String(),
            'ends_at' => $this->ends_at?->copy()->setTimezone('Asia/Riyadh')->toIso8601String(),
            'usage_limit' => $this->usage_limit,
            'per_user_limit' => $this->per_user_limit,
            'is_active' => $this->is_active,
        ];
    }
}
