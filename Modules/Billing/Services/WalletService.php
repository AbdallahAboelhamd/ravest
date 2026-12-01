<?php

namespace Modules\Billing\Services;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Enums\WalletTransactionType;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Models\WalletTransaction;
use RuntimeException;

/**
 * Ledger primitives for wallet money movement. Cash model v0.2: the only
 * wallet in active use is the platform revenue wallet (owner platform/0).
 *
 * Invariants (AGENT_MISTRAL.md Phase 3):
 * - Every write happens inside the caller's transaction with the wallet row
 *   locked (lockForUpdate) and balance_after computed under that lock.
 * - Ledger rows are append-only: reversals create new entries, nothing is
 *   ever updated or deleted.
 * - balance_after is the wallet TOTAL (pending + available) after the entry.
 * - Credits with a hold land in pending_balance and carry available_at; they
 *   are promoted to available_balance later (no ledger row — the wallet total
 *   does not change, so the ledger stays truthful).
 */
class WalletService
{
    /**
     * The platform revenue wallet. Convention: owner platform/0
     * (docs/module-contracts.md §3).
     */
    public function platformWallet(): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['owner_type' => 'platform', 'owner_id' => 0],
            ['currency' => Money::CURRENCY],
        );
    }

    /**
     * Append a credit entry. When $availableAt is in the future the amount
     * lands in pending_balance; otherwise it is spendable immediately.
     * Idempotent: a duplicate (wallet, reference, reason) returns the
     * existing entry instead of double-crediting.
     */
    public function credit(
        Wallet $wallet,
        Money $amount,
        WalletTransactionReason $reason,
        string $referenceType,
        int $referenceId,
        ?CarbonImmutable $availableAt = null,
        ?int $paymentId = null,
    ): WalletTransaction {
        $held = $availableAt !== null && $availableAt->isFuture();

        return DB::transaction(function () use ($wallet, $amount, $reason, $referenceType, $referenceId, $availableAt, $paymentId, $held) {
            $wallet = $this->lock($wallet);

            $pending = $wallet->pending_balance;
            $available = $wallet->available_balance;
            $balanceAfter = bcadd(bcadd($pending, $available, 2), $amount->toString(), 2);

            if ($held) {
                $pending = bcadd($pending, $amount->toString(), 2);
            } else {
                $available = bcadd($available, $amount->toString(), 2);
            }

            try {
                $entry = WalletTransaction::query()->create([
                    'wallet_id' => $wallet->id,
                    'payment_id' => $paymentId,
                    'amount' => $amount->toString(),
                    'type' => WalletTransactionType::Credit,
                    'reason' => $reason,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'balance_after' => $balanceAfter,
                    'available_at' => $availableAt,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Idempotency via wt_ref_unique: this reference was already
                // credited — return the existing entry, touch nothing.
                return WalletTransaction::query()
                    ->where('wallet_id', $wallet->id)
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->where('reason', $reason)
                    ->firstOrFail();
            }

            $wallet->pending_balance = $pending;
            $wallet->available_balance = $available;
            $wallet->last_activity_at = CarbonImmutable::now();
            $wallet->save();

            return $entry;
        });
    }

    /**
     * Append a debit entry drawn from available_balance first, then from
     * pending_balance if the available pool is short (one row, one
     * balance_after — the UNIQUE reference constraint forbids splitting a
     * reference across two rows). With $availableOnly the debit must come
     * out of available_balance entirely (payout holds). Throws when short.
     */
    public function debit(
        Wallet $wallet,
        Money $amount,
        WalletTransactionReason $reason,
        string $referenceType,
        int $referenceId,
        bool $availableOnly = false,
    ): WalletTransaction {
        return DB::transaction(function () use ($wallet, $amount, $reason, $referenceType, $referenceId, $availableOnly) {
            $wallet = $this->lock($wallet);

            $total = bcadd($wallet->pending_balance, $wallet->available_balance, 2);
            $pool = $availableOnly ? $wallet->available_balance : $total;
            if (bccomp($pool, $amount->toString(), 2) < 0) {
                throw new RuntimeException(sprintf(
                    'Insufficient %s balance: has %s, needs %s (wallet %d).',
                    $availableOnly ? 'available' : 'wallet',
                    $pool,
                    $amount->toString(),
                    $wallet->id,
                ));
            }

            $balanceAfter = bcsub($total, $amount->toString(), 2);

            try {
                $entry = WalletTransaction::query()->create([
                    'wallet_id' => $wallet->id,
                    'amount' => $amount->toString(),
                    'type' => WalletTransactionType::Debit,
                    'reason' => $reason,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'balance_after' => $balanceAfter,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Idempotency via wt_ref_unique: this reference was already
                // debited — return the existing entry, touch nothing.
                return WalletTransaction::query()
                    ->where('wallet_id', $wallet->id)
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->where('reason', $reason)
                    ->firstOrFail();
            }

            // Draw from available first; spill over into pending unless the
            // debit is available-only (payout holds never touch pending).
            $fromAvailable = bccomp($wallet->available_balance, $amount->toString(), 2) >= 0
                ? $amount->toString()
                : $wallet->available_balance;
            $fromPending = $availableOnly ? '0.00' : bcsub($amount->toString(), $fromAvailable, 2);

            $wallet->available_balance = bcsub($wallet->available_balance, $fromAvailable, 2);
            $wallet->pending_balance = bcsub($wallet->pending_balance, $fromPending, 2);
            $wallet->last_activity_at = CarbonImmutable::now();
            $wallet->save();

            return $entry;
        });
    }

    /**
     * Move matured pending credits into available_balance. No ledger rows:
     * the wallet total is unchanged, only the pending→available split moves.
     * Pass a wallet to promote just that one; omit to sweep every wallet.
     * Returns the total amount promoted.
     */
    public function promoteMatured(?Wallet $wallet = null): string
    {
        $wallets = $wallet !== null
            ? collect([$this->lock($wallet)])
            : Wallet::query()->where('pending_balance', '>', 0)->orderBy('id')->lockForUpdate()->get();

        $promoted = '0.00';

        foreach ($wallets as $w) {
            if (bccomp($w->pending_balance, '0.00', 2) <= 0) {
                continue;
            }

            // Sum of credited amounts whose hold has expired. Debits draw
            // from available first, so pending only shrinks via spill-over;
            // min(pending, matured) keeps the total consistent either way.
            $matured = (string) WalletTransaction::query()
                ->where('wallet_id', $w->id)
                ->where('type', WalletTransactionType::Credit)
                ->whereNotNull('available_at')
                ->where('available_at', '<=', CarbonImmutable::now())
                ->sum('amount');

            $amount = bccomp($matured, $w->pending_balance, 2) > 0
                ? $w->pending_balance
                : $matured;

            if (bccomp($amount, '0.00', 2) <= 0) {
                continue;
            }

            $w->pending_balance = bcsub($w->pending_balance, $amount, 2);
            $w->available_balance = bcadd($w->available_balance, $amount, 2);
            $w->save();

            $promoted = bcadd($promoted, $amount, 2);
        }

        return $promoted;
    }

    private function lock(Wallet $wallet): Wallet
    {
        return Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
    }
}
