<?php

namespace App\Models;

use Database\Factories\OrderSettlementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'status',
    'settled_at',
    'laundry_gross',
    'commission_rate_snapshot',
    'commission_type_snapshot',
    'platform_commission',
    'laundry_net',
    'driver_pickup_earned',
    'driver_delivery_earned',
    'points_discount_borne_by_platform',
    'platform_net',
])]
class OrderSettlement extends Model
{
    /** @use HasFactory<OrderSettlementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            // SettlementStatus lives in the Orders module (agent A) — kept as string here.
            'status' => 'string',
            'settled_at' => 'datetime',
            'laundry_gross' => 'decimal:2',
            'commission_rate_snapshot' => 'decimal:2',
            'platform_commission' => 'decimal:2',
            'laundry_net' => 'decimal:2',
            'driver_pickup_earned' => 'decimal:2',
            'driver_delivery_earned' => 'decimal:2',
            'points_discount_borne_by_platform' => 'decimal:2',
            'platform_net' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
