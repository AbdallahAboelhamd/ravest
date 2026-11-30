<?php

namespace Modules\Engagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Engagement\Database\Factories\PointTransactionFactory;
use Modules\Engagement\Enums\PointTransactionReason;

#[Fillable([
    'user_id',
    'points',
    'reason',
    'reference_type',
    'reference_id',
    'balance_after',
    'expires_at',
])]
class PointTransaction extends Model
{
    /** @use HasFactory<PointTransactionFactory> */
    use HasFactory;

    // Append-only points ledger — rows are never updated.
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'reason' => PointTransactionReason::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
