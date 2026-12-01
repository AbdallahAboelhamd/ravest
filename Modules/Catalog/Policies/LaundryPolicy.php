<?php

namespace Modules\Catalog\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;

class LaundryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('laundries.view') || $user->can('laundries.manage');
    }

    public function view(User $user, Laundry $laundry): bool
    {
        return $user->can('laundries.view') || $user->can('laundries.manage') || $this->owns($user, $laundry) || $this->staffHas($user, $laundry, 'profile.edit');
    }

    public function update(User $user, Laundry $laundry): bool
    {
        return $user->can('laundries.manage') || $this->owns($user, $laundry) || $this->staffHas($user, $laundry, 'profile.edit');
    }

    public function approve(User $user): bool
    {
        return $user->can('laundries.approve');
    }

    public function manageServices(User $user, Laundry $laundry): bool
    {
        return $user->can('laundries.manage') || $this->owns($user, $laundry) || $this->staffHas($user, $laundry, 'services.manage');
    }

    public function manageStaff(User $user, Laundry $laundry): bool
    {
        return $user->can('laundries.manage') || $this->owns($user, $laundry) || $this->staffHas($user, $laundry, 'staff.manage');
    }

    private function owns(User $user, Laundry $laundry): bool
    {
        return (int) $laundry->owner_id === (int) $user->getKey()
            && $user->hasRole(UserRole::LaundryOwner->value, 'web');
    }

    private function staffHas(User $user, Laundry $laundry, string $permission): bool
    {
        $staff = LaundryStaff::query()
            ->where('laundry_id', $laundry->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        if (! $staff || ! $user->hasRole(UserRole::LaundryStaff->value, 'web')) {
            return false;
        }

        return $staff->permissions === null || in_array($permission, $staff->permissions, true);
    }
}
