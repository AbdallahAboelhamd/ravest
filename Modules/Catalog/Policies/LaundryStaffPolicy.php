<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\LaundryStaff;

class LaundryStaffPolicy
{
    public function manage(User $user, LaundryStaff $staff): bool
    {
        return $user->can('manageStaff', $staff->laundry);
    }
}
