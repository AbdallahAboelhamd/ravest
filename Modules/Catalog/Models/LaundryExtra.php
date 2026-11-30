<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\LaundryExtraFactory;
use Modules\Orders\Models\OrderExtra;

class LaundryExtra extends Model
{
    /** @use HasFactory<LaundryExtraFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['laundry_id', 'name_ar', 'name_en', 'price', 'pricing_unit', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): LaundryExtraFactory
    {
        return LaundryExtraFactory::new();
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function orderExtras(): HasMany
    {
        return $this->hasMany(OrderExtra::class);
    }
}
