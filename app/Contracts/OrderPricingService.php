<?php

namespace App\Contracts;

use App\Support\PricingInput;
use App\Support\PricingResult;

interface OrderPricingService
{
    /** Price snapshot at order time (estimated). Pure function — no DB writes. */
    public function quote(PricingInput $input): PricingResult;

    /**
     * Persist actual quantities/weights submitted by LaundryOps (B).
     * The implementer owns the order_items write — callers NEVER write
     * order_items directly. Actuals land in order_items.actual_quantity /
     * actual_weight_kg; estimated columns stay untouched.
     *
     * @param  array<int, array{order_item_id: int, actual_quantity?: float|string|null, actual_weight_kg?: float|string|null}>  $actuals
     */
    public function recordActuals(int $orderId, array $actuals): void;

    /** Recalculate after actual quantities/weights are recorded (called by Logistics).
     *  Does not write to orders; A updates totals on PriceAdjustmentDecided. */
    public function recalculateFromActuals(int $orderId): PricingResult;
}
