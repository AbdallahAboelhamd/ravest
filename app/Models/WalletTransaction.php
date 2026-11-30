<?php

namespace App\Models;

use App\Enums\WalletTransactionReason;
use App\Enums\WalletTransactionType;
use Database\Factories\WalletTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'wallet_id',
    'payment_id',
    'amount',
    'type',
    'reason',
    'reference_type',
    'reference_id',
    'balance_after',
    'available_at',
])]
class WalletTransaction extends Model
{
    /** @use HasFactory<WalletTransactionFactory> */
    use HasFactory;

    // Append-only money ledger — rows are never updated.
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => WalletTransactionType::class,
            'reason' => WalletTransactionReason::class,
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'available_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
