<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\GarmentTypeFactory;
use Modules\Orders\Models\OrderItem;

class GarmentType extends Model
{
    /** @use HasFactory<GarmentTypeFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['name_ar', 'name_en', 'icon', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): GarmentTypeFactory
    {
        return GarmentTypeFactory::new();
    }

    public function servicePrices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
