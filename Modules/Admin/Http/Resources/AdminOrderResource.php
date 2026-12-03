<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Orders\Http\Resources\OrderItemResource;
use Modules\Orders\Http\Resources\OrderStatusHistoryResource;

class AdminOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'is_urgent' => $this->is_urgent,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
                'phone' => $this->customer->phone,
            ]),
            'laundry' => $this->whenLoaded('laundry', fn () => [
                'id' => $this->laundry->id,
                'name_ar' => $this->laundry->name_ar,
                'name_en' => $this->laundry->name_en,
                'status' => $this->laundry->status?->value ?? $this->laundry->status,
            ]),
            'addresses' => [
                'pickup' => $this->pickup_address_snapshot,
                'delivery' => $this->delivery_address_snapshot,
            ],
            'contact_phone' => $this->contact_phone,
            'scheduled' => [
                'pickup_at' => $this->pickup_scheduled_at,
                'delivery_at' => $this->delivery_scheduled_at,
                'estimated_ready_at' => $this->estimated_ready_at,
            ],
            'totals' => [
                'items_subtotal' => $this->items_subtotal,
                'extras_total' => $this->extras_total,
                'pickup_fee' => $this->pickup_fee,
                'delivery_fee' => $this->delivery_fee,
                'extra_fee' => $this->extra_fee,
                'offer_discount' => $this->offer_discount,
                'points_discount' => $this->points_discount,
                'vat_amount' => $this->vat_amount,
                'total' => $this->total,
                'cash_amount_due' => $this->cash_amount_due,
                'platform_fee' => $this->platform_fee,
                'platform_fee_paid_at' => $this->platform_fee_paid_at,
            ],
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'extras' => $this->whenLoaded('extras'),
            'status_history' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(fn ($a) => [
                'id' => $a->id,
                'leg' => $a->leg?->value ?? $a->leg,
                'status' => $a->status?->value ?? $a->status,
                'is_active' => $a->is_active,
                'trip_fee_snapshot' => $a->trip_fee_snapshot,
                'distance_km' => $a->distance_km,
                'assigned_at' => $a->assigned_at,
                'completed_at' => $a->completed_at,
                'driver' => $a->relationLoaded('driver') && $a->driver !== null ? [
                    'id' => $a->driver->id,
                    'user_id' => $a->driver->user_id,
                    'name' => $a->driver->relationLoaded('user') ? $a->driver->user?->name : null,
                ] : null,
            ])->values()),
            'pickup' => $this->whenLoaded('pickup', fn () => $this->pickup === null ? null : [
                'received_at' => $this->pickup->received_at,
                'pieces_count' => $this->pickup->pieces_count,
                'weight_kg' => $this->pickup->weight_kg,
                'cash_collected_amount' => $this->pickup->cash_collected_amount,
                'cash_handed_amount' => $this->pickup->cash_handed_amount,
                'laundry_received_at' => $this->pickup->laundry_received_at,
                'photos' => $this->pickup->photos,
                'condition_notes' => $this->pickup->condition_notes,
            ]),
            'delivery' => $this->whenLoaded('delivery', fn () => $this->delivery === null ? null : [
                'delivered_at' => $this->delivery->delivered_at,
                'verified_at' => $this->delivery->verified_at,
                'signature_url' => $this->delivery->signature_url,
                'photos' => $this->delivery->photos,
            ]),
            'price_adjustments' => $this->whenLoaded('priceAdjustments'),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($p) => [
                'id' => $p->id,
                'type' => $p->type?->value ?? $p->type,
                'gateway' => $p->gateway,
                'gateway_ref' => $p->gateway_ref,
                'amount' => $p->amount,
                'refunded_amount' => $p->refunded_amount,
                'currency' => $p->currency,
                'status' => $p->status?->value ?? $p->status,
                'paid_at' => $p->paid_at,
                'refunded_at' => $p->refunded_at,
                'metadata' => $p->metadata,
            ])->values()),
            'settlement' => $this->whenLoaded('settlement', fn () => $this->settlement === null ? null : [
                'status' => $this->settlement->status,
                'settled_at' => $this->settlement->settled_at,
                'platform_fee_collected' => $this->settlement->platform_fee_collected,
                'cash_amount_due' => $this->settlement->cash_amount_due,
                'cash_collected' => $this->settlement->cash_collected,
                'cash_handed_to_laundry' => $this->settlement->cash_handed_to_laundry,
                'laundry_price' => $this->settlement->laundry_price,
                'pickup_trip_fee_paid' => $this->settlement->pickup_trip_fee_paid,
                'delivery_trip_fee_paid' => $this->settlement->delivery_trip_fee_paid,
                'platform_net' => $this->settlement->platform_net,
            ]),
            'complaints' => $this->whenLoaded('complaints', fn () => $this->complaints->map(fn ($c) => [
                'id' => $c->id,
                'category' => $c->category,
                'status' => $c->status?->value ?? $c->status,
                'liability' => $c->liability,
                'resolution' => $c->resolution,
                'resolved_at' => $c->resolved_at,
            ])->values()),
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
            'completed_at' => $this->completed_at,
            'placed_at' => $this->placed_at,
            'created_at' => $this->created_at,
        ];
    }
}
