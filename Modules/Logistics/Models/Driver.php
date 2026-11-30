<?php

namespace Modules\Logistics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Logistics\Database\Factories\DriverFactory;
use Modules\Logistics\Enums\DriverStatus;
use Modules\Logistics\Enums\DriverVehicleType;

class Driver extends Model
{
    /** @use HasFactory<DriverFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'user_id', 'vehicle_type', 'plate_number', 'availability', 'status', 'last_lat', 'last_lng',
        'last_seen_at', 'rating_avg', 'rating_count',
    ];

    protected function casts(): array
    {
        return [
            'vehicle_type' => DriverVehicleType::class,
            'status' => DriverStatus::class,
            'last_lat' => 'decimal:7',
            'last_lng' => 'decimal:7',
            'last_seen_at' => 'datetime',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
        ];
    }

    protected static function newFactory(): DriverFactory
    {
        return DriverFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DriverDocument::class);
    }

    public function jobOffers(): HasMany
    {
        return $this->hasMany(DriverJobOffer::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DriverAssignment::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(DriverLocation::class);
    }
}
