<?php

namespace Modules\LaundryOps\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderPriceAdjustmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'old_total' => $this->old_total,
            'new_total' => $this->new_total,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'decided_at' => $this->decided_at,
        ];
    }
}
