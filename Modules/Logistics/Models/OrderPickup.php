<?php

namespace Modules\Logistics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Logistics\Database\Factories\OrderPickupFactory;
use Modules\Orders\Models\Order;

class OrderPickup extends Model
{
    /** @use HasFactory<OrderPickupFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id', 'driver_assignment_id', 'received_at', 'pieces_count', 'weight_kg', 'handed_to_laundry_at',
        'laundry_received_at', 'laundry_received_by', 'cash_collected_amount', 'cash_handed_amount', 'cash_collected_at',
        'cash_collected_by', 'cash_handed_to_laundry_at', 'cash_handed_to_laundry_by',
        'code_attempts', 'code_locked_until', 'photos', 'condition_notes',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'pieces_count' => 'integer',
            'weight_kg' => 'decimal:3',
            'handed_to_laundry_at' => 'datetime',
            'laundry_received_at' => 'datetime',
            'cash_collected_amount' => 'decimal:2',
            'cash_handed_amount' => 'decimal:2',
            'cash_collected_at' => 'datetime',
            'cash_handed_to_laundry_at' => 'datetime',
            'code_attempts' => 'integer',
            'code_locked_until' => 'datetime',
            'photos' => 'array',
        ];
    }

    protected static function newFactory(): OrderPickupFactory
    {
        return OrderPickupFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DriverAssignment::class, 'driver_assignment_id');
    }

    public function laundryReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'laundry_received_by');
    }

    public function cashCollector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cash_collected_by');
    }

    public function cashHandoverActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cash_handed_to_laundry_by');
    }
}
