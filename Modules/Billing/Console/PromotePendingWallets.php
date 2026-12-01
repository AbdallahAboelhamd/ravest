<?php

namespace Modules\Billing\Console;

use Illuminate\Console\Command;
use Modules\Billing\Services\WalletService;

class PromotePendingWallets extends Command
{
    protected $signature = 'billing:promote-pending-wallets';

    protected $description = 'Promote matured pending wallet credits (payout hold expiry) into available balances';

    public function handle(WalletService $wallets): int
    {
        $promoted = $wallets->promoteMatured();

        $this->info("Promoted {$promoted} SAR of matured pending credits to available balances.");

        return self::SUCCESS;
    }
}
