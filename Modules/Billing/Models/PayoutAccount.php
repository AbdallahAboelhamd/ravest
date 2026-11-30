<?php

namespace Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Billing\Database\Factories\PayoutAccountFactory;
use Modules\Billing\Enums\PayoutAccountType;

#[Fillable([
    'owner_type',
    'owner_id',
    'type',
    'account_number',
    'bank_name',
    'account_holder_name',
    'iban_last4',
    'iban_hash',
    'currency',
    'is_default',
    'is_verified',
    'verified_at',
    'verified_by',
    'is_current',
])]
#[Hidden(['account_number', 'account_holder_name', 'iban_hash'])]
class PayoutAccount extends Model
{
    /** @use HasFactory<PayoutAccountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => PayoutAccountType::class,
            'account_number' => 'encrypted',
            'account_holder_name' => 'encrypted',
            'is_default' => 'boolean',
            'is_verified' => 'boolean',
            'is_current' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
