<?php

namespace Modules\Orders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'pickup_code' => $this->pickup_code,
            'delivery_code' => $this->delivery_code,
            'laundry_id' => $this->laundry_id,
            'pickup_address' => $this->pickup_address_snapshot,
            'delivery_address' => $this->delivery_address_snapshot,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'extras' => $this->whenLoaded('extras'),
            'status_history' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'totals' => [
                'items_subtotal' => $this->items_subtotal,
                'extras_total' => $this->extras_total,
                'pickup_fee' => $this->pickup_fee,
                'delivery_fee' => $this->delivery_fee,
                'extra_fee' => $this->extra_fee,
                'offer_discount' => $this->offer_discount,
                'vat_amount' => $this->vat_amount,
                'cash_amount_due' => $this->cash_amount_due,
                'platform_fee' => $this->platform_fee,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
