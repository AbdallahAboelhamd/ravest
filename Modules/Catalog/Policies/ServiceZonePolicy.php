<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\ServiceZone;

class ServiceZonePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('zones.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('zones.manage');
    }

    public function update(User $user, ServiceZone $serviceZone): bool
    {
        return $user->can('zones.manage');
    }

    public function delete(User $user, ServiceZone $serviceZone): bool
    {
        return $user->can('zones.manage');
    }
}
