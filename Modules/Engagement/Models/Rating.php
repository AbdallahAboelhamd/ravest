<?php

namespace Modules\Engagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Engagement\Database\Factories\RatingFactory;
use Modules\Engagement\Enums\RatingsRaterType;
use Modules\Engagement\Enums\RatingsTargetType;
use Modules\Orders\Models\Order;

#[Fillable([
    'order_id',
    'rater_type',
    'rater_id',
    'target_type',
    'target_id',
    'score',
    'comment',
])]
class Rating extends Model
{
    /** @use HasFactory<RatingFactory> */
    use HasFactory;

    // Immutable once submitted.
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'rater_type' => RatingsRaterType::class,
            'target_type' => RatingsTargetType::class,
            'score' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rater_id');
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }
}
