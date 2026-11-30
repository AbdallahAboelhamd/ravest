<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\OfferFactory;
use Modules\Orders\Models\OfferRedemption;
use Modules\Orders\Models\Order;

class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'laundry_id', 'name_ar', 'name_en', 'discount_type', 'value', 'code', 'starts_at',
        'ends_at', 'usage_limit', 'used_count', 'per_user_limit', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_user_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): OfferFactory
    {
        return OfferFactory::new();
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(OfferRedemption::class);
    }
}
