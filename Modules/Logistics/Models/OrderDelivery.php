<?php

namespace Modules\Logistics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Logistics\Database\Factories\OrderDeliveryFactory;
use Modules\Orders\Models\Order;

class OrderDelivery extends Model
{
    /** @use HasFactory<OrderDeliveryFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id', 'driver_assignment_id', 'delivered_at', 'verified_at', 'signature_url', 'code_attempts',
        'code_locked_until', 'photos', 'cash_handed_to_laundry_at', 'cash_handed_to_laundry_by',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'verified_at' => 'datetime',
            'code_attempts' => 'integer',
            'code_locked_until' => 'datetime',
            'photos' => 'array',
            'cash_handed_to_laundry_at' => 'datetime',
        ];
    }

    protected static function newFactory(): OrderDeliveryFactory
    {
        return OrderDeliveryFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DriverAssignment::class, 'driver_assignment_id');
    }

    public function cashHandoverActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cash_handed_to_laundry_by');
    }
}
