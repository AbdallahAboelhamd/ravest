<?php

namespace Modules\Orders\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Service;
use Modules\Orders\Database\Factories\OrderItemFactory;

class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id', 'service_id', 'garment_type_id', 'garment_name_ar', 'garment_name_en', 'name_ar', 'name_en',
        'quantity', 'actual_quantity', 'unit', 'unit_price', 'line_total', 'notes', 'weight_kg', 'actual_weight_kg',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'actual_quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'weight_kg' => 'decimal:3',
            'actual_weight_kg' => 'decimal:3',
        ];
    }

    protected static function newFactory(): OrderItemFactory
    {
        return OrderItemFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function garmentType(): BelongsTo
    {
        return $this->belongsTo(GarmentType::class);
    }
}
