<?php

namespace Modules\Logistics\Services;

use App\Contracts\DriverEarningsCalculator;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Logistics\Models\DriverAssignment;

class CashDriverEarningsCalculator implements DriverEarningsCalculator
{
    public function calculate(Model $assignment): Money
    {
        if (! $assignment instanceof DriverAssignment) {
            throw new InvalidArgumentException('A driver assignment is required.');
        }

        return Money::of((string) $assignment->trip_fee_snapshot);
    }
}
