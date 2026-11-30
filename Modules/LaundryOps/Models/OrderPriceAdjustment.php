<?php

namespace Modules\LaundryOps\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\LaundryOps\Database\Factories\OrderPriceAdjustmentFactory;
use Modules\Orders\Enums\PriceAdjustmentStatus;
use Modules\Orders\Models\Order;

class OrderPriceAdjustment extends Model
{
    /** @use HasFactory<OrderPriceAdjustmentFactory> */
    use HasFactory;

    protected $fillable = ['order_id', 'staff_id', 'old_total', 'new_total', 'reason', 'status', 'decided_at'];

    protected function casts(): array
    {
        return [
            'old_total' => 'decimal:2',
            'new_total' => 'decimal:2',
            'status' => PriceAdjustmentStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    protected static function newFactory(): OrderPriceAdjustmentFactory
    {
        return OrderPriceAdjustmentFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
