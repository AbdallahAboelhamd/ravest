<?php

namespace App\Contracts;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

interface DriverEarningsCalculator
{
    /**
     * Cash model — a driver's per-leg earning is the zone leg fee
     * (`pickup_fee`/`delivery_fee`) snapshotted on the assignment and kept
     * out of the cash collected from the customer.
     * Returns the snapshot amount; there is no weight×rate + distance×rate formula
     * and no platform payout for order work.
     */
    public function calculate(Model $assignment): Money;
}
