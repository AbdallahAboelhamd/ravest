<?php

namespace Modules\Logistics\Policies;

use App\Models\User;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Logistics\Models\DriverAssignment;

class DriverAssignmentPolicy
{
    public function operate(User $user, DriverAssignment $assignment): bool
    {
        if ($assignment->driver()->where('user_id', $user->id)->exists()) {
            return true;
        }

        if ($assignment->order->laundry()->where('owner_id', $user->id)->exists() && $user->hasRole('laundry_owner', 'web')) {
            return true;
        }
        $staff = LaundryStaff::query()->where('laundry_id', $assignment->order->laundry_id)->where('user_id', $user->id)->first();

        return $staff !== null && ($staff->permissions === null || in_array('orders.manage', $staff->permissions, true));
    }
}
