<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Events\PayoutFailed;
use Modules\Billing\Events\PayoutPaid;
use Modules\Billing\Models\Payout;
use Modules\Billing\Models\PayoutAccount;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Services\PayoutService;
use Modules\Billing\Services\WalletService;

class PayoutApiTest extends AdminTestCase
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

        $this->wallets->credit($this->wallet, Money::of('200.00'), WalletTransactionReason::Settlement, 'order', 1);
    }

    private function pendingPayout(): Payout
    {
        return app(PayoutService::class)->request($this->wallet->id, $this->account->id, Money::of('100.00'));
    }

    public function test_listing_requires_payouts_view(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/payouts')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'payouts.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/payouts')->assertOk();
    }

    public function test_mark_paid_sets_status_reference_and_audits(): void
    {
        Event::fake([PayoutPaid::class]);
        $payout = $this->pendingPayout();
        $actor = $this->userWithPermission(UserRole::Admin, 'payouts.mark_paid');

        $this->actingAs($actor)
            ->postJson("/api/v1/admin/payouts/{$payout->id}/mark-paid", ['reference' => 'TRX-7788'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.reference', 'TRX-7788');

        $payout->refresh();
        $this->assertSame(PayoutStatus::Paid, $payout->status);
        $this->assertNotNull($payout->processed_at);
        $this->assertSame($actor->id, $payout->processed_by);

        $this->assertDatabaseHas('audit_logs', ['action' => 'payout.marked_paid', 'subject_id' => $payout->id]);
        Event::assertDispatched(PayoutPaid::class);
    }

    public function test_mark_paid_without_a_reference_is_rejected(): void
    {
        $payout = $this->pendingPayout();
        $actor = $this->userWithPermission(UserRole::Admin, 'payouts.mark_paid');

        $this->actingAs($actor)
            ->postJson("/api/v1/admin/payouts/{$payout->id}/mark-paid", ['reference' => ''])
            ->assertUnprocessable();

        $this->assertSame(PayoutStatus::Pending, $payout->refresh()->status);
    }

    public function test_marking_a_paid_payout_paid_again_conflicts(): void
    {
        $payout = $this->pendingPayout();
        $actor = $this->userWithPermission(UserRole::Admin, 'payouts.mark_paid');

        $this->actingAs($actor)->postJson("/api/v1/admin/payouts/{$payout->id}/mark-paid", ['reference' => 'TRX-1'])->assertOk();
        $this->actingAs($actor)->postJson("/api/v1/admin/payouts/{$payout->id}/mark-paid", ['reference' => 'TRX-2'])->assertConflict();
    }

    public function test_mark_failed_returns_the_hold_to_the_wallet_and_audits(): void
    {
        Event::fake([PayoutFailed::class]);
        $payout = $this->pendingPayout();
        $actor = $this->userWithPermission(UserRole::Admin, 'payouts.mark_paid');

        // Requesting held 100.00 of the 200.00 available.
        $this->actingAs($actor)
            ->postJson("/api/v1/admin/payouts/{$payout->id}/mark-failed", ['reason' => 'Bank rejected IBAN'])
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');

        $this->assertSame('200.00', (string) $this->wallet->refresh()->available_balance, 'hold released back');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payout.marked_failed', 'subject_id' => $payout->id]);
        Event::assertDispatched(PayoutFailed::class);
    }
}
