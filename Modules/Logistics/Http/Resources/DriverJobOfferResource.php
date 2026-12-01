<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverJobOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'leg' => $this->leg->value,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at,
            'order' => $this->whenLoaded('order', fn (): array => [
                'order_number' => $this->order->order_number,
                'status' => $this->order->status->value,
                'pickup_address' => $this->leg->value === 'pickup' ? $this->order->pickup_address_snapshot : null,
                'delivery_address' => $this->leg->value === 'delivery' ? $this->order->delivery_address_snapshot : null,
                'laundry' => ['name' => $this->order->laundry->name_en, 'address' => $this->order->laundry->address_line],
            ]),
        ];
    }
}
