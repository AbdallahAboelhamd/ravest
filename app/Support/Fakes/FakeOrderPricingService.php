<?php

namespace App\Support\Fakes;

use App\Contracts\OrderPricingService;
use App\Support\PricingInput;
use App\Support\PricingResult;

class FakeOrderPricingService implements OrderPricingService
{
    use PendingImplementation;

    public function quote(PricingInput $input): PricingResult
    {
        $this->pending('Agent Codex (Orders)');
    }

    public function recordActuals(int $orderId, array $actuals): void
    {
        $this->pending('Agent Codex (Orders)');
    }

    public function recalculateFromActuals(int $orderId): PricingResult
    {
        $this->pending('Agent Codex (Orders)');
    }
}
