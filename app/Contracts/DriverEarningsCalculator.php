<?php

namespace App\Contracts;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

interface DriverEarningsCalculator
{
    /**
     * earned = weight_kg × rate_per_kg + distance_km × rate_per_km
     *        + fee_snapshot + extra_fee_snapshot  (all from assignment snapshots).
     * Rounded once at the end, half-up.
     */
    public function calculate(Model $assignment): Money;
}
