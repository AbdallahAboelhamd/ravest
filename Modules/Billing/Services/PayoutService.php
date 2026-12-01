<?php

namespace Modules\Billing\Services;

use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Events\PayoutFailed;
use Modules\Billing\Events\PayoutPaid;
use Modules\Billing\Models\Payout;
use Modules\Billing\Models\PayoutAccount;
use Modules\Billing\Models\Wallet;
use RuntimeException;

/**
 * Payout lifecycle. The hold is deducted from available_balance AT REQUEST
 * (and returned on failure) — AGENT_MISTRAL.md Phase 3. `reference` is
 * required when a payout is marked paid (gateway/bank trace).
 */
class PayoutService
{
    public function __construct(private WalletService $wallets) {}

    /**
     * Request a payout: validates the minimum amount and the wallet's
     * available balance, deducts the hold immediately, snapshots the payout
     * account and records the payout as pending.
     */
    public function request(int $walletId, int $payoutAccountId, Money $amount, ?int $requestedBy = null): Payout
    {
        $min = Settings::money('payout.min_amount');
        if ($amount->isNegative() || $amount->isZero() || $min->greaterThan($amount)) {
            throw new RuntimeException(sprintf(
                'Payout amount %s is below the minimum %s.',
                $amount->toString(),
                $min->toString(),
            ));
        }

        return DB::transaction(function () use ($walletId, $payoutAccountId, $amount, $requestedBy) {
            $wallet = Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();
            $account = PayoutAccount::query()->whereKey($payoutAccountId)->lockForUpdate()->firstOrFail();

            if ($account->owner_type !== $wallet->owner_type || (int) $account->owner_id !== (int) $wallet->owner_id) {
                throw new RuntimeException('Payout account does not belong to the wallet owner.');
            }

            $payout = Payout::query()->create([
                'wallet_id' => $wallet->id,
                'payout_account_id' => $account->id,
                'payout_account_snapshot' => $this->snapshot($account),
                'payee_type' => $account->owner_type,
                'payee_id' => $account->owner_id,
                'amount' => $amount->toString(),
                'currency' => Money::CURRENCY,
                'status' => PayoutStatus::Pending,
                'requested_at' => CarbonImmutable::now(),
                'requested_by' => $requestedBy,
            ]);

            // Hold deducted at request — ledger row + balance under the
            // wallet lock, available only (never touches pending holds).
            // Throws (rolling the payout row back) when available is short.
            $this->wallets->debit($wallet, $amount, WalletTransactionReason::Payout, 'payout', $payout->id, availableOnly: true);

            return $payout;
        });
    }

    /**
     * Mark a payout paid. `reference` (bank/gateway trace) is REQUIRED —
     * a paid payout without one is unauditable and rejected here.
     */
    public function markPaid(int $payoutId, string $reference, ?int $processedBy = null): Payout
    {
        if (trim($reference) === '') {
            throw new RuntimeException('A paid payout requires a non-empty reference.');
        }

        return DB::transaction(function () use ($payoutId, $reference, $processedBy) {
            $payout = $this->lockPayout($payoutId);

            if (! in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing], true)) {
                throw new RuntimeException("Payout [{$payoutId}] is {$payout->status->value} — cannot mark paid.");
            }

            $payout->status = PayoutStatus::Paid;
            $payout->reference = $reference;
            $payout->processed_at = CarbonImmutable::now();
            $payout->processed_by = $processedBy;
            $payout->save();

            event(new PayoutPaid($payout->id, $payout->wallet_id, Money::of((string) $payout->amount), $reference));

            return $payout;
        });
    }

    /**
     * Mark a payout failed and return the held amount to the wallet's
     * available balance (reason=adjustment, ref=payout).
     */
    public function markFailed(int $payoutId, string $reason, ?int $processedBy = null): Payout
    {
        return DB::transaction(function () use ($payoutId, $reason, $processedBy) {
            $payout = $this->lockPayout($payoutId);

            if (! in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing], true)) {
                throw new RuntimeException("Payout [{$payoutId}] is {$payout->status->value} — cannot mark failed.");
            }

            $payout->status = PayoutStatus::Failed;
            $payout->failure_reason = $reason;
            $payout->processed_at = CarbonImmutable::now();
            $payout->processed_by = $processedBy;
            $payout->save();

            $this->wallets->credit(
                Wallet::query()->findOrFail($payout->wallet_id),
                Money::of((string) $payout->amount),
                WalletTransactionReason::Adjustment,
                'payout',
                $payout->id,
            );

            event(new PayoutFailed($payout->id, $payout->wallet_id, Money::of((string) $payout->amount), $reason));

            return $payout;
        });
    }

    /**
     * Beneficiary snapshot taken at request time: identifiers only — no
     * raw account number, no hash (PayoutAccount is the system of record).
     */
    private function snapshot(PayoutAccount $account): array
    {
        return [
            'payout_account_id' => $account->id,
            'type' => $account->type instanceof \BackedEnum ? $account->type->value : (string) $account->type,
            'bank_name' => $account->bank_name,
            'account_holder_name' => $account->account_holder_name,
            'iban_last4' => $account->iban_last4,
            'currency' => $account->currency,
        ];
    }

    private function lockPayout(int $payoutId): Payout
    {
        return Payout::query()->whereKey($payoutId)->lockForUpdate()->firstOrFail();
    }
}
