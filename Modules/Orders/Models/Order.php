<?php

namespace Modules\Orders\Models;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Admin\Models\AdminNote;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\Offer;
use Modules\Catalog\Models\ServiceZone;
use Modules\LaundryOps\Models\LaundryCycle;
use Modules\LaundryOps\Models\LaundryOrderNote;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\OrderDelivery;
use Modules\Logistics\Models\OrderPickup;
use Modules\Orders\Database\Factories\OrderFactory;
use Modules\Orders\Enums\OrderPaymentStatus;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'order_number', 'customer_id', 'laundry_id', 'status', 'pickup_address_id', 'delivery_address_id',
        'pickup_zone_id', 'delivery_zone_id', 'pickup_address_snapshot', 'delivery_address_snapshot',
        'contact_phone', 'pickup_scheduled_at', 'delivery_scheduled_at', 'estimated_ready_at', 'is_urgent',
        'platform_fee', 'cash_amount_due', 'platform_fee_paid_at', 'estimated_total', 'final_total',
        'items_subtotal', 'extras_total', 'pickup_fee', 'delivery_fee', 'extra_fee', 'vat_amount', 'offer_id',
        'offer_discount', 'points_discount', 'total', 'payment_status', 'payment_expires_at',
        'placed_at', 'accepted_at', 'completed_at', 'cancelled_at', 'cancelled_by_role', 'cancel_reason',
        'status_changed_at', 'customer_confirmed_at', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => OrderPaymentStatus::class,
            'pickup_address_snapshot' => 'array',
            'delivery_address_snapshot' => 'array',
            'is_urgent' => 'boolean',
            'platform_fee' => 'decimal:2',
            'cash_amount_due' => 'decimal:2',
            'estimated_total' => 'decimal:2',
            'final_total' => 'decimal:2',
            'items_subtotal' => 'decimal:2',
            'extras_total' => 'decimal:2',
            'pickup_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'extra_fee' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'offer_discount' => 'decimal:2',
            'points_discount' => 'decimal:2',
            'total' => 'decimal:2',
            'pickup_code' => 'encrypted',
            'delivery_code' => 'encrypted',
            'pickup_scheduled_at' => 'datetime',
            'delivery_scheduled_at' => 'datetime',
            'estimated_ready_at' => 'datetime',
            'platform_fee_paid_at' => 'datetime',
            'payment_expires_at' => 'datetime',
            'placed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function pickupAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'pickup_address_id');
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'delivery_address_id');
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(ServiceZone::class, 'pickup_zone_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(ServiceZone::class, 'delivery_zone_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(OrderExtra::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    public function offerRedemptions(): HasMany
    {
        return $this->hasMany(OfferRedemption::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DriverAssignment::class);
    }

    public function pickup(): HasOne
    {
        return $this->hasOne(OrderPickup::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(OrderDelivery::class);
    }

    public function priceAdjustments(): HasMany
    {
        return $this->hasMany(OrderPriceAdjustment::class);
    }

    public function laundryNotes(): HasMany
    {
        return $this->hasMany(LaundryOrderNote::class);
    }

    public function laundryCycles(): HasMany
    {
        return $this->hasMany(LaundryCycle::class);
    }

    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable');
    }
}
