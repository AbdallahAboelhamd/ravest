<?php

namespace Modules\Logistics\Models;

use App\Enums\AssignmentLeg;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Logistics\Database\Factories\DriverAssignmentFactory;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Orders\Enums\AssignedBy;
use Modules\Orders\Models\Order;

class DriverAssignment extends Model
{
    /** @use HasFactory<DriverAssignmentFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id', 'driver_id', 'leg', 'status', 'is_active', 'assigned_by', 'assigned_by_user_id', 'offer_id',
        'assigned_at', 'started_at', 'arrived_at', 'completed_at', 'cancelled_at', 'cancelled_by_role',
        'cancel_reason', 'driver_compensable', 'trip_fee_snapshot', 'trip_fee_paid_at', 'trip_fee_confirmed_at',
        'distance_km', 'distance_source', 'weight_kg', 'earned_calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'leg' => AssignmentLeg::class,
            'status' => DriverAssignmentStatus::class,
            'is_active' => 'boolean',
            'assigned_by' => AssignedBy::class,
            'driver_compensable' => 'boolean',
            'trip_fee_snapshot' => 'decimal:2',
            'distance_km' => 'decimal:2',
            'weight_kg' => 'decimal:3',
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'arrived_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'trip_fee_paid_at' => 'datetime',
            'trip_fee_confirmed_at' => 'datetime',
            'earned_calculated_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DriverAssignmentFactory
    {
        return DriverAssignmentFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function assignedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(DriverJobOffer::class, 'offer_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(DriverLocation::class);
    }
}
