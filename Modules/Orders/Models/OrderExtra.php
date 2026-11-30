<?php

namespace Modules\Orders\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Orders\Database\Factories\OrderExtraFactory;

class OrderExtra extends Model
{
    /** @use HasFactory<OrderExtraFactory> */
    use HasFactory;

    protected $fillable = ['order_id', 'laundry_extra_id', 'name_ar', 'name_en', 'price', 'pricing_unit', 'quantity'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'quantity' => 'integer'];
    }

    protected static function newFactory(): OrderExtraFactory
    {
        return OrderExtraFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function laundryExtra(): BelongsTo
    {
        return $this->belongsTo(LaundryExtra::class);
    }
}
