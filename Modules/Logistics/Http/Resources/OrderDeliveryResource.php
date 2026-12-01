<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['order_id' => $this->order_id, 'delivered_at' => $this->delivered_at, 'verified_at' => $this->verified_at];
    }
}
