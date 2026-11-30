<?php

namespace App\Contracts;

use App\Support\CommissionRule;
use Carbon\CarbonInterface;

interface CommissionResolver
{
    /** Priority most-specific first: (laundry + category) ← laundry ← category ← global,
     *  respecting effective_from <= $at < effective_to. */
    public function resolve(int $laundryId, ?int $categoryId, CarbonInterface $at): CommissionRule;
}
