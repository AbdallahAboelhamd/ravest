<?php

namespace App\Support\Fakes;

use App\Contracts\SettlementService;
use App\Support\Money;

class FakeSettlementService implements SettlementService
{
    use PendingImplementation;

    public function settle(int $orderId): int
    {
        $this->pending('Agent Mistral (Billing)');
    }

    public function reverse(int $orderId, string $reason, ?Money $amount = null): void
    {
        $this->pending('Agent Mistral (Billing)');
    }
}
