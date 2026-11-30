<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\LaundryZoneFactory;

class LaundryZone extends Model
{
    /** @use HasFactory<LaundryZoneFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['laundry_id', 'service_zone_id', 'extra_fee'];

    protected function casts(): array
    {
        return ['extra_fee' => 'decimal:2'];
    }

    protected static function newFactory(): LaundryZoneFactory
    {
        return LaundryZoneFactory::new();
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function serviceZone(): BelongsTo
    {
        return $this->belongsTo(ServiceZone::class);
    }
}
