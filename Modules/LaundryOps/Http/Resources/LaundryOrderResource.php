<?php

namespace Modules\LaundryOps\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LaundryOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'estimated_total' => $this->estimated_total,
            'final_total' => $this->final_total,
            'cash_amount_due' => $this->cash_amount_due,
            'pickup_scheduled_at' => $this->pickup_scheduled_at,
            'delivery_scheduled_at' => $this->delivery_scheduled_at,
            'created_at' => $this->created_at,
        ];
    }
}
