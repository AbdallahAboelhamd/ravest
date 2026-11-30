<?php

namespace Modules\Logistics\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Logistics\Database\Factories\DriverLocationFactory;

class DriverLocation extends Model
{
    /** @use HasFactory<DriverLocationFactory> */
    use HasFactory;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $fillable = ['driver_id', 'driver_assignment_id', 'lat', 'lng', 'recorded_at'];

    protected function casts(): array
    {
        return ['lat' => 'decimal:7', 'lng' => 'decimal:7', 'recorded_at' => 'datetime'];
    }

    protected static function newFactory(): DriverLocationFactory
    {
        return DriverLocationFactory::new();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DriverAssignment::class, 'driver_assignment_id');
    }
}
