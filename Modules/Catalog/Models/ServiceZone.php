<?php

namespace Modules\Catalog\Models;

use App\Models\Address;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Database\Factories\ServiceZoneFactory;
use Modules\Orders\Models\Order;

class ServiceZone extends Model
{
    /** @use HasFactory<ServiceZoneFactory> */
    use HasFactory;

    protected $fillable = ['city', 'district', 'center_lat', 'center_lng', 'radius_km', 'pickup_fee', 'delivery_fee', 'polygon', 'is_active'];

    protected function casts(): array
    {
        return [
            'center_lat' => 'decimal:7',
            'center_lng' => 'decimal:7',
            'radius_km' => 'decimal:2',
            'pickup_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'polygon' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): ServiceZoneFactory
    {
        return ServiceZoneFactory::new();
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function laundries(): BelongsToMany
    {
        return $this->belongsToMany(Laundry::class, 'laundry_zones')
            ->withPivot(['extra_fee', 'deleted_at'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function pickupOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'pickup_zone_id');
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'delivery_zone_id');
    }
}
