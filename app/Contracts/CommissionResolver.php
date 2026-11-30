<?php

namespace App\Contracts;

use App\Support\CommissionRule;
use Carbon\CarbonInterface;

/**
 * @deprecated Cash model v0.2 — the platform earns ONLY the flat `platform.fee`
 * per order. No percentage/fixed commission on orders. Kept for a possible
 * future commission-on-subscription model; do not bind in new code.
 */
interface CommissionResolver
{
    /** Priority most-specific first: (laundry + category) ← laundry ← category ← global,
     *  respecting effective_from <= $at < effective_to. */
    public function resolve(int $laundryId, ?int $categoryId, CarbonInterface $at): CommissionRule;
}
