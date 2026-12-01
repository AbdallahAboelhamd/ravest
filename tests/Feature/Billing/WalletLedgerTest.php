<?php

namespace Tests\Feature\Billing;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Enums\WalletTransactionType;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Models\WalletTransaction;
use Modules\Billing\Services\WalletService;
use RuntimeException;

class WalletLedgerTest extends BillingTestCase
{
    public function test_platform_wallet_is_created_once_with_the_platform_owner_convention(): void
    {
        $service = app(WalletService::class);

        $first = $service->platformWallet();
        $second = $service->platformWallet();

        $this->assertSame($first->id, $second->id);
        $this->assertSame('platform', $first->owner_type);
        $this->assertSame(0, $first->owner_id);
        $this->assertSame('SAR', $first->currency);
    }

    public function test_immediate_credit_lands_in_available_and_records_balance_after(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $entry = $wallets->credit($wallet, Money::of('3.00'), WalletTransactionReason::Settlement, 'order', 1);

        $this->assertSame(WalletTransactionType::Credit->value, $entry->type->value);
        $this->assertSame('3.00', (string) $entry->balance_after);
        $this->assertNull($entry->available_at);
        $this->assertSame('3.00', (string) $wallet->fresh()->available_balance);
        $this->assertSame('0.00', (string) $wallet->fresh()->pending_balance);
    }

    public function test_held_credit_lands_in_pending_and_is_promoted_when_mature(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $wallets->credit($wallet, Money::of('3.00'), WalletTransactionReason::Settlement, 'order', 1, availableAt: CarbonImmutable::now()->addHour());

        $wallet->refresh();
        $this->assertSame('3.00', (string) $wallet->pending_balance);
        $this->assertSame('0.00', (string) $wallet->available_balance);
        $this->assertSame('3.00', (string) WalletTransaction::sole()->balance_after);

        // Not mature yet: nothing promoted.
        $this->assertSame('0.00', $wallets->promoteMatured($wallet));

        // Mature the hold, then promote: pending -> available, no new ledger
        // row (the total never changed).
        WalletTransaction::query()->update(['available_at' => CarbonImmutable::now()->subMinute()]);
        $promoted = $wallets->promoteMatured($wallet);

        $this->assertSame('3.00', $promoted);
        $wallet->refresh();
        $this->assertSame('0.00', (string) $wallet->pending_balance);
        $this->assertSame('3.00', (string) $wallet->available_balance);
        $this->assertSame(1, WalletTransaction::count());
    }

    public function test_duplicate_reference_credit_is_idempotent(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $first = $wallets->credit($wallet, Money::of('3.00'), WalletTransactionReason::Settlement, 'order', 1);
        $second = $wallets->credit($wallet, Money::of('3.00'), WalletTransactionReason::Settlement, 'order', 1);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, WalletTransaction::count());
        $this->assertSame('3.00', (string) $wallet->fresh()->available_balance);
    }

    public function test_debit_draws_from_available_first_then_pending(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $wallets->credit($wallet, Money::of('2.00'), WalletTransactionReason::Settlement, 'order', 1);
        $wallets->credit($wallet, Money::of('5.00'), WalletTransactionReason::Settlement, 'order', 2, availableAt: CarbonImmutable::now()->addHour());

        $entry = $wallets->debit($wallet, Money::of('3.00'), WalletTransactionReason::RefundClawback, 'order', 1);

        $this->assertSame('4.00', (string) $entry->balance_after);
        $wallet->refresh();
        $this->assertSame('0.00', (string) $wallet->available_balance);
        $this->assertSame('4.00', (string) $wallet->pending_balance);
    }

    public function test_debit_beyond_total_throws_and_writes_nothing(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();
        $wallets->credit($wallet, Money::of('2.00'), WalletTransactionReason::Settlement, 'order', 1);

        try {
            $wallets->debit($wallet, Money::of('3.00'), WalletTransactionReason::Payout, 'payout', 1);
            $this->fail('Expected insufficient-balance exception.');
        } catch (RuntimeException) {
            $this->assertSame(1, WalletTransaction::count());
            $this->assertSame('2.00', (string) $wallet->fresh()->available_balance);
        }
    }

    public function test_ledger_rows_are_append_only_and_chained(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $wallets->credit($wallet, Money::of('3.00'), WalletTransactionReason::Settlement, 'order', 1);
        $wallets->debit($wallet, Money::of('1.00'), WalletTransactionReason::RefundClawback, 'order', 1);

        $entries = WalletTransaction::orderBy('id')->get();
        $this->assertSame(2, $entries->count());
        $this->assertSame('3.00', (string) $entries[0]->balance_after);
        $this->assertSame('2.00', (string) $entries[1]->balance_after);
        $this->assertSame('2.00', (string) $wallet->fresh()->available_balance);
    }

    public function test_promote_matured_sweeps_all_wallets(): void
    {
        $wallets = app(WalletService::class);

        // Second wallet (non-platform owner) with a matured hold.
        $other = Wallet::create(['owner_type' => 'laundry', 'owner_id' => 7, 'currency' => 'SAR']);
        $wallets->credit($other, Money::of('1.00'), WalletTransactionReason::Adjustment, 'order', 9, availableAt: CarbonImmutable::now()->addHour());
        $wallets->credit($wallets->platformWallet(), Money::of('2.00'), WalletTransactionReason::Settlement, 'order', 10, availableAt: CarbonImmutable::now()->addHour());

        // Mature both holds.
        WalletTransaction::query()->update(['available_at' => CarbonImmutable::now()->subHour()]);

        $this->assertSame('3.00', $wallets->promoteMatured());
        $this->assertSame('1.00', (string) $other->fresh()->available_balance);
        $this->assertSame('2.00', (string) $wallets->platformWallet()->fresh()->available_balance);
    }

    public function test_wallet_transactions_have_no_updated_at(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();
        $entry = $wallets->credit($wallet, Money::of('1.00'), WalletTransactionReason::Settlement, 'order', 1);

        $this->assertNull($entry->updated_at);
        $this->assertNotNull($entry->created_at);
    }
}
