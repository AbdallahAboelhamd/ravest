<?php

namespace App\Contracts;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

interface DriverEarningsCalculator
{
    /**
     * Cash model v0.2 — a driver's per-leg earning is the flat trip fee paid IN CASH
     * by the laundry (driver.trip_fee setting, snapshotted on the assignment).
     * Returns the snapshot amount; there is no weight×rate + distance×rate formula
     * and no platform payout for order work.
     */
    public function calculate(Model $assignment): Money;
}
