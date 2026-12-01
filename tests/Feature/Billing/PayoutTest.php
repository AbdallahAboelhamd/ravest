<?php

namespace Tests\Feature\Billing;

use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Events\PayoutFailed;
use Modules\Billing\Events\PayoutPaid;
use Modules\Billing\Models\Payout;
use Modules\Billing\Models\PayoutAccount;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Models\WalletTransaction;
use Modules\Billing\Services\PayoutService;
use Modules\Billing\Services\WalletService;
use RuntimeException;

class PayoutTest extends BillingTestCase
{
    private WalletService $wallets;

    private Wallet $wallet;

    private PayoutAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallets = app(WalletService::class);
        $this->wallet = $this->wallets->platformWallet();
        $this->account = PayoutAccount::create([
            'owner_type' => 'platform',
            'owner_id' => 0,
            'type' => 'iban',
            'account_number' => 'SA0000000000000000000000',
            'bank_name' => 'SNB',
            'account_holder_name' => 'Ravest Platform',
            'iban_last4' => '0000',
            'currency' => 'SAR',
        ]);
    }

    private function fundWallet(string $amount): void
    {
        $this->wallets->credit($this->wallet, Money::of($amount), WalletTransactionReason::Settlement, 'order', random_int(1, 999999));
    }

    public function test_request_deducts_the_hold_at_request_and_snapshots_the_account(): void
    {
        $this->fundWallet('100.00');

        $payout = app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('50.00'));

        $this->assertSame(PayoutStatus::Pending->value, $payout->status->value);
        $this->assertSame('50.00', (string) $payout->amount);
        $this->assertSame('SAR', $payout->currency);
        $this->assertSame('platform', $payout->payee_type);
        $this->assertSame(0, $payout->payee_id);
        $this->assertNotNull($payout->requested_at);

        // Beneficiary snapshot: identifiers only, no raw account data.
        $snapshot = $payout->payout_account_snapshot;
        $this->assertSame('SNB', $snapshot['bank_name']);
        $this->assertSame('0000', $snapshot['iban_last4']);
        $this->assertArrayNotHasKey('account_number', $snapshot);

        $this->wallet->refresh();
        $this->assertSame('50.00', (string) $this->wallet->available_balance);

        // The hold hit the ledger at request time.
        $hold = WalletTransaction::where('reason', 'payout')->sole();
        $this->assertSame('debit', $hold->type->value);
        $this->assertSame('payout', $hold->reference_type);
        $this->assertSame($payout->id, $hold->reference_id);
        $this->assertSame('50.00', (string) $hold->balance_after);
    }

    public function test_request_below_the_minimum_amount_throws(): void
    {
        $this->fundWallet('100.00');

        $this->expectException(RuntimeException::class);
        app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('10.00'));
    }

    public function test_request_beyond_available_balance_throws_and_rolls_back(): void
    {
        $this->fundWallet('50.00');

        try {
            app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('50.01'));
            $this->fail('Expected insufficient-balance exception.');
        } catch (RuntimeException) {
            $this->assertSame(0, Payout::count());
            $this->assertSame(1, WalletTransaction::count());
            $this->assertSame('50.00', (string) $this->wallet->fresh()->available_balance);
        }
    }

    public function test_request_with_another_owners_payout_account_throws(): void
    {
        $foreign = PayoutAccount::create([
            'owner_type' => 'driver',
            'owner_id' => 42,
            'type' => 'iban',
            'account_number' => 'SA1111111111',
            'bank_name' => 'RJHI',
            'account_holder_name' => 'Some Driver',
            'iban_last4' => '1111',
            'currency' => 'SAR',
        ]);

        $this->expectException(RuntimeException::class);
        app(PayoutService::class)->request($this->wallet->id, $foreign->id, Money::of('50.00'));
    }

    public function test_mark_paid_requires_a_reference(): void
    {
        $this->fundWallet('100.00');
        $payout = app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('50.00'));

        $this->expectException(RuntimeException::class);
        app(PayoutService::class)->markPaid($payout->id, '  ');
    }

    public function test_mark_paid_records_reference_and_emits_payout_paid(): void
    {
        Event::fake([PayoutPaid::class]);
        $this->fundWallet('100.00');
        $payout = app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('50.00'));

        $paid = app(PayoutService::class)->markPaid($payout->id, 'TRX-20261204-001');

        $this->assertSame(PayoutStatus::Paid->value, $paid->status->value);
        $this->assertSame('TRX-20261204-001', $paid->reference);
        $this->assertNotNull($paid->processed_at);

        // Money already left the wallet at request — nothing more moves.
        $this->assertSame('50.00', (string) $this->wallet->fresh()->available_balance);
        $this->assertSame(2, WalletTransaction::count());

        Event::assertDispatched(PayoutPaid::class, fn (PayoutPaid $e) => $e->payoutId === $payout->id
            && $e->reference === 'TRX-20261204-001'
            && $e->amount->toString() === '50.00');
    }

    public function test_mark_failed_returns_the_hold_and_emits_payout_failed(): void
    {
        Event::fake([PayoutFailed::class]);
        $this->fundWallet('100.00');
        $payout = app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('50.00'));

        $failed = app(PayoutService::class)->markFailed($payout->id, 'bank rejected the transfer');

        $this->assertSame(PayoutStatus::Failed->value, $failed->status->value);
        $this->assertSame('bank rejected the transfer', $failed->failure_reason);

        // Hold returned to available via an adjustment credit.
        $refund = WalletTransaction::where('reason', 'adjustment')->sole();
        $this->assertSame('credit', $refund->type->value);
        $this->assertSame('payout', $refund->reference_type);
        $this->assertSame($payout->id, $refund->reference_id);

        $this->wallet->refresh();
        $this->assertSame('100.00', (string) $this->wallet->available_balance);

        Event::assertDispatched(PayoutFailed::class, fn (PayoutFailed $e) => $e->payoutId === $payout->id
            && $e->reason === 'bank rejected the transfer');
    }

    public function test_a_paid_payout_cannot_be_marked_failed(): void
    {
        $this->fundWallet('100.00');
        $service = app(PayoutService::class);
        $payout = $service->request($this->wallet->id, $this->account->id, Money::of('50.00'));
        $service->markPaid($payout->id, 'TRX-1');

        $this->expectException(RuntimeException::class);
        $service->markFailed($payout->id, 'late failure');
    }
}
