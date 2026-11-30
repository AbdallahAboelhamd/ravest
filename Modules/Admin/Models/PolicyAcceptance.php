<?php

namespace Modules\Admin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Database\Factories\PolicyAcceptanceFactory;

#[Fillable([
    'user_id',
    'policy_id',
    'accepted_at',
    'ip',
])]
#[Hidden(['ip'])]
class PolicyAcceptance extends Model
{
    /** @use HasFactory<PolicyAcceptanceFactory> */
    use HasFactory;

    // Append-only acceptance record.
    const CREATED_AT = 'accepted_at';

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }
}
