<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\LaundryExtra;

class LaundryExtraPolicy
{
    public function manage(User $user, LaundryExtra $extra): bool
    {
        return $user->can('manageServices', $extra->laundry);
    }
}
