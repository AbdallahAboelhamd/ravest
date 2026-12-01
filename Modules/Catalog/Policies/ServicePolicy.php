<?php

namespace Modules\Catalog\Policies;

use App\Models\User;
use Modules\Catalog\Models\Service;

class ServicePolicy
{
    public function view(User $user, Service $service): bool
    {
        return $service->is_active && $service->laundry?->status === 'approved';
    }

    public function manage(User $user, Service $service): bool
    {
        return $user->can('manageServices', $service->laundry);
    }
}
