<?php

namespace Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Billing\Database\Factories\PayoutFactory;
use Modules\Billing\Enums\PayoutStatus;

#[Fillable([
    'wallet_id',
    'payout_account_id',
    'payout_account_snapshot',
    'payee_type',
    'payee_id',
    'amount',
    'currency',
    'status',
    'requested_at',
    'requested_by',
    'processed_at',
    'processed_by',
    'reference',
    'failure_reason',
    'batch_reference',
])]
class Payout extends Model
{
    /** @use HasFactory<PayoutFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PayoutStatus::class,
            'payout_account_snapshot' => 'array',
            'amount' => 'decimal:2',
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
