<?php

namespace Modules\Catalog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Orders\Models\Order;

class Laundry extends Model
{
    /** @use HasFactory<LaundryFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'owner_id', 'name_ar', 'name_en', 'slug', 'logo', 'phone', 'email', 'address_line',
        'lat', 'lng', 'working_hours', 'is_open', 'status', 'rating_avg', 'rating_count',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'working_hours' => 'array',
            'is_open' => 'boolean',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
        ];
    }

    protected static function newFactory(): LaundryFactory
    {
        return LaundryFactory::new();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(LaundryStaff::class);
    }

    public function serviceZones(): BelongsToMany
    {
        return $this->belongsToMany(ServiceZone::class, 'laundry_zones')
            ->withPivot(['extra_fee', 'deleted_at'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(LaundryDocument::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function servicePrices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(LaundryExtra::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function isFavoriteBy(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        $favorites = $this->relationLoaded('favorites')
            ? $this->favorites
            : $this->favorites()->where('user_id', $userId)->get();

        return $favorites->contains('user_id', $userId);
    }
}
