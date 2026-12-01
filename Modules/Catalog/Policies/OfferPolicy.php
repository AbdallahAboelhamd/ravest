<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\Offer;

class OfferPolicy
{
    public function manage(User $user, Offer $offer): bool
    {
        return $user->can('manageServices', $offer->laundry);
    }
}
