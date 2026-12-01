<?php

namespace Modules\Logistics\Policies;

use App\Models\User;
use Modules\Logistics\Models\Driver;

class DriverPolicy
{
    public function operate(User $user): bool
    {
        return Driver::query()->where('user_id', $user->id)->exists();
    }
}
