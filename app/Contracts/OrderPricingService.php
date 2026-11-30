<?php

namespace App\Contracts;

use App\Support\PricingInput;
use App\Support\PricingResult;

interface OrderPricingService
{
    /** Price snapshot at order time (estimated). Pure function — no DB writes. */
    public function quote(PricingInput $input): PricingResult;

    /** Recalculate after actual quantities/weights are recorded (called by Logistics).
     *  Does not write to orders; A updates totals on PriceAdjustmentDecided. */
    public function recalculateFromActuals(int $orderId): PricingResult;
}
