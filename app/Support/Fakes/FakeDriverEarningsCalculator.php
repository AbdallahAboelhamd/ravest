<?php

namespace App\Support\Fakes;

use App\Contracts\DriverEarningsCalculator;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class FakeDriverEarningsCalculator implements DriverEarningsCalculator
{
    use PendingImplementation;

    public function calculate(Model $assignment): Money
    {
        $this->pending('Agent Codex (Logistics)');
    }
}
