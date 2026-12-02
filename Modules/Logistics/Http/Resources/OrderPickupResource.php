<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderPickupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->order_id,
            'received_at' => $this->received_at,
            'cash_collected_amount' => $this->cash_collected_amount,
            'cash_handed_amount' => $this->cash_handed_amount,
            'cash_collected_at' => $this->cash_collected_at,
            'handed_to_laundry_at' => $this->handed_to_laundry_at,
            'laundry_received_at' => $this->laundry_received_at,
            'cash_handed_to_laundry_at' => $this->cash_handed_to_laundry_at,
            'pieces_count' => $this->pieces_count,
            'weight_kg' => $this->weight_kg,
        ];
    }
}
