<?php

namespace Tests\Feature\Billing;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Services\WalletService;

class PromotePendingWalletsCommandTest extends BillingTestCase
{
    public function test_the_command_promotes_only_the_matured_hold(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $wallets->credit($wallet, Money::of('2.00'), WalletTransactionReason::Settlement, 'order', 1, availableAt: CarbonImmutable::now()->addHour());
        $wallets->credit($wallet, Money::of('5.00'), WalletTransactionReason::Settlement, 'order', 2, availableAt: CarbonImmutable::now()->addHours(48));

        $this->travel(2)->hours();

        $this->artisan('billing:promote-pending-wallets')
            ->expectsOutputToContain('Promoted 2.00 SAR')
            ->assertSuccessful();

        $wallet->refresh();
        $this->assertSame(2.0, (float) $wallet->available_balance);
        $this->assertSame(5.0, (float) $wallet->pending_balance);
    }

    public function test_the_command_is_a_noop_when_nothing_has_matured(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->platformWallet();

        $wallets->credit($wallet, Money::of('5.00'), WalletTransactionReason::Settlement, 'order', 1, availableAt: CarbonImmutable::now()->addDay());

        $this->artisan('billing:promote-pending-wallets')->assertSuccessful();

        $wallet->refresh();
        $this->assertSame(0.0, (float) $wallet->available_balance);
        $this->assertSame(5.0, (float) $wallet->pending_balance);
    }
}
