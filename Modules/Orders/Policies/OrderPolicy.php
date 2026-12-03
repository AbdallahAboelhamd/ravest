<?php

namespace Modules\Orders\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Modules\Orders\Models\Order;

class OrderPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Customer->value);
    }

    public function view(User $user, Order $order): bool
    {
        return $order->customer_id === $user->id
            || $user->hasRole([UserRole::Admin->value, UserRole::AdminStaff->value]);
    }
}
