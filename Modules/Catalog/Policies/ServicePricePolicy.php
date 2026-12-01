<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\ServicePrice;

class ServicePricePolicy
{
    public function manage(User $user, ServicePrice $price): bool
    {
        return $user->can('manageServices', $price->laundry);
    }
}
