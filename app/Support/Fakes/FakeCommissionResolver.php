<?php

namespace App\Support\Fakes;

use App\Contracts\CommissionResolver;
use App\Support\CommissionRule;
use Carbon\CarbonInterface;

class FakeCommissionResolver implements CommissionResolver
{
    use PendingImplementation;

    public function resolve(int $laundryId, ?int $categoryId, CarbonInterface $at): CommissionRule
    {
        $this->pending('Agent Mistral (Billing)');
    }
}
