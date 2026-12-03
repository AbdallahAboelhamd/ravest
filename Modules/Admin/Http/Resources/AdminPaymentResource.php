<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => $this->order === null ? null : [
                'order_number' => $this->order->order_number,
                'status' => $this->order->status?->value ?? $this->order->status,
                'customer' => $this->order->relationLoaded('customer') && $this->order->customer !== null ? [
                    'id' => $this->order->customer->id,
                    'name' => $this->order->customer->name,
                    'email' => $this->order->customer->email,
                ] : null,
                'laundry' => $this->order->relationLoaded('laundry') && $this->order->laundry !== null ? [
                    'id' => $this->order->laundry->id,
                    'name_ar' => $this->order->laundry->name_ar,
                ] : null,
            ]),
            'type' => $this->type?->value ?? $this->type,
            'gateway' => $this->gateway,
            'gateway_ref' => $this->gateway_ref,
            'parent_payment_id' => $this->parent_payment_id,
            'amount' => $this->amount,
            'refunded_amount' => $this->refunded_amount,
            'currency' => $this->currency,
            'status' => $this->status?->value ?? $this->status,
            'paid_at' => $this->paid_at,
            'refunded_at' => $this->refunded_at,
            'failure_reason' => $this->failure_reason,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
