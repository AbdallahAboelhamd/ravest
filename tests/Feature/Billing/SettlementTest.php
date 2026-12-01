<?php

namespace Tests\Feature\Billing;

use App\Models\Setting;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Enums\WalletTransactionType;
use Modules\Billing\Events\OrderSettled;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Models\WalletTransaction;
use Modules\Billing\Services\SettlementService;
use RuntimeException;

class SettlementTest extends BillingTestCase
{
    public function test_settle_creates_cash_flow_record_and_credits_platform_wallet_with_hold(): void
    {
        Setting::where('key', 'payout.hold_hours')->update(['value' => 24]);
        Event::fake([OrderSettled::class]);

        $order = $this->makeOrder(['platform_fee' => '3.00', 'cash_amount_due' => '60.00', 'points_discount' => '1.50']);

        $settlementId = app(SettlementService::class)->settle($order->id);

        $settlement = OrderSettlement::findOrFail($settlementId);
        $this->assertSame('settled', $settlement->status);
        $this->assertNotNull($settlement->settled_at);
        $this->assertSame('3.00', (string) $settlement->platform_fee_collected);
        $this->assertSame('60.00', (string) $settlement->cash_amount_due);
        $this->assertSame('1.50', (string) $settlement->points_discount_borne_by_platform);
        $this->assertSame('3.00', (string) $settlement->platform_net);

        // Platform wallet credited for the fee only, held (pending).
        $wallet = Wallet::where('owner_type', 'platform')->where('owner_id', 0)->firstOrFail();
        $this->assertSame('3.00', (string) $wallet->pending_balance);
        $this->assertSame('0.00', (string) $wallet->available_balance);

        $entry = WalletTransaction::where('wallet_id', $wallet->id)->sole();
        $this->assertSame(WalletTransactionType::Credit->value, $entry->type->value);
        $this->assertSame(WalletTransactionReason::Settlement->value, $entry->reason->value);
        $this->assertSame('order', $entry->reference_type);
        $this->assertSame($order->id, $entry->reference_id);
        $this->assertSame('3.00', (string) $entry->balance_after);
        $this->assertNotNull($entry->available_at);
        $this->assertTrue($entry->available_at->isFuture());

        Event::assertDispatched(OrderSettled::class, fn (OrderSettled $e) => $e->orderId === $order->id
            && $e->settlementId === $settlementId);
    }

    public function test_settle_takes_collected_amount_from_the_paid_charge_payment(): void
    {
        $order = $this->makeOrder(['platform_fee' => '3.00']);
        Payment::create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'gateway' => 'fake',
            'amount' => '2.50',
            'currency' => 'SAR',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        $settlementId = app(SettlementService::class)->settle($order->id);

        $this->assertSame('2.50', (string) OrderSettlement::findOrFail($settlementId)->platform_fee_collected);
    }

    public function test_settle_is_idempotent_per_order(): void
    {
        $order = $this->makeOrder(['platform_fee' => '3.00']);
        $service = app(SettlementService::class);

        $first = $service->settle($order->id);
        $second = $service->settle($order->id);

        $this->assertSame($first, $second);
        $this->assertSame(1, OrderSettlement::where('order_id', $order->id)->count());
        $this->assertSame(1, WalletTransaction::count());
        $this->assertSame('3.00', (string) Wallet::where('owner_type', 'platform')->sole()->available_balance);
    }

    public function test_settle_with_zero_fee_records_cash_flow_but_no_wallet_entry(): void
    {
        $order = $this->makeOrder(['platform_fee' => '0.00']);

        $settlementId = app(SettlementService::class)->settle($order->id);

        $this->assertSame('0.00', (string) OrderSettlement::findOrFail($settlementId)->platform_fee_collected);
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_reverse_full_claws_back_the_fee_and_marks_the_settlement_reversed(): void
    {
        $order = $this->makeOrder(['platform_fee' => '3.00']);
        $service = app(SettlementService::class);
        $settlementId = $service->settle($order->id);

        $service->reverse($order->id, 'order cancelled');

        $this->assertSame('reversed', OrderSettlement::findOrFail($settlementId)->status);
        $this->assertSame(1, OrderSettlement::where('order_id', $order->id)->count());

        $wallet = Wallet::where('owner_type', 'platform')->sole();
        $this->assertSame('0.00', (string) $wallet->available_balance);
        $this->assertSame('0.00', (string) $wallet->pending_balance);

        $clawback = WalletTransaction::where('reason', WalletTransactionReason::RefundClawback->value)->sole();
        $this->assertSame(WalletTransactionType::Debit->value, $clawback->type->value);
        $this->assertSame('order', $clawback->reference_type);
        $this->assertSame($order->id, $clawback->reference_id);
        $this->assertSame('0.00', (string) $clawback->balance_after);
    }

    public function test_reverse_partial_keeps_settlement_and_reduces_the_wallet(): void
    {
        $order = $this->makeOrder(['platform_fee' => '3.00']);
        $service = app(SettlementService::class);
        $service->settle($order->id);

        $service->reverse($order->id, 'partial refund of platform fee', Money::of('1.00'));

        $this->assertSame('settled', OrderSettlement::where('order_id', $order->id)->sole()->status);
        $wallet = Wallet::where('owner_type', 'platform')->sole();
        $this->assertSame('2.00', (string) $wallet->available_balance);
    }

    public function test_reverse_is_idempotent_for_full_reversal(): void
    {
        $order = $this->makeOrder(['platform_fee' => '3.00']);
        $service = app(SettlementService::class);
        $service->settle($order->id);

        $service->reverse($order->id, 'order cancelled');
        $service->reverse($order->id, 'order cancelled');

        // One clawback entry, one settlement row, wallet back to zero.
        $this->assertSame(1, WalletTransaction::where('reason', WalletTransactionReason::RefundClawback->value)->count());
        $this->assertSame('0.00', (string) Wallet::where('owner_type', 'platform')->sole()->available_balance);
    }

    public function test_reverse_without_settlement_throws(): void
    {
        $order = $this->makeOrder();

        $this->expectException(RuntimeException::class);
        app(SettlementService::class)->reverse($order->id, 'order cancelled');
    }
}
