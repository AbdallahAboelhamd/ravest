<?php

namespace Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\Offer;
use Modules\Orders\Database\Factories\OfferRedemptionFactory;

class OfferRedemption extends Model
{
    /** @use HasFactory<OfferRedemptionFactory> */
    use HasFactory;

    public const CREATED_AT = 'redeemed_at';

    public const UPDATED_AT = null;

    protected $fillable = ['offer_id', 'user_id', 'order_id', 'redeemed_at', 'released_at'];

    protected function casts(): array
    {
        return ['redeemed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    protected static function newFactory(): OfferRedemptionFactory
    {
        return OfferRedemptionFactory::new();
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
