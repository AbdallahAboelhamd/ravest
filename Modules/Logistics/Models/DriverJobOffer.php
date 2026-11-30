<?php

namespace Modules\Logistics\Models;

use App\Enums\AssignmentLeg;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Logistics\Database\Factories\DriverJobOfferFactory;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Orders\Models\Order;

class DriverJobOffer extends Model
{
    /** @use HasFactory<DriverJobOfferFactory> */
    use HasFactory;

    protected $fillable = ['order_id', 'driver_id', 'leg', 'status', 'sent_at', 'responded_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'leg' => AssignmentLeg::class,
            'status' => DriverJobOfferStatus::class,
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DriverJobOfferFactory
    {
        return DriverJobOfferFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
