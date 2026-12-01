<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Billing\Database\Factories\OrderSettlementFactory;
use Modules\Orders\Models\Order;

#[Fillable([
    'order_id',
    'status',
    'settled_at',
    'platform_fee_collected',
    'cash_amount_due',
    'cash_collected',
    'cash_handed_to_laundry',
    'laundry_price',
    'pickup_trip_fee_paid',
    'delivery_trip_fee_paid',
    'points_discount_borne_by_platform',
    'platform_net',
])]
// Cash model v0.2 (docs/module-contracts.md §0.2): a cash-flow record for the
// order — platform fee (the only online/platform money) plus physical-cash
// milestones. Not a wallet-distribution ledger.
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
            'platform_fee_collected' => 'decimal:2',
            'cash_amount_due' => 'decimal:2',
            'cash_collected' => 'decimal:2',
            'cash_handed_to_laundry' => 'decimal:2',
            'laundry_price' => 'decimal:2',
            'pickup_trip_fee_paid' => 'decimal:2',
            'delivery_trip_fee_paid' => 'decimal:2',
            'points_discount_borne_by_platform' => 'decimal:2',
            'platform_net' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        // Order belongs to the Orders module (agent A) — resolved at runtime.
        return $this->belongsTo(Order::class);
    }
}
