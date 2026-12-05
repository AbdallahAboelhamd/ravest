<?php

namespace Modules\Admin\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\Models\Broadcast;

class BroadcastService
{
    /**
     * Active users matching the broadcast audience. zone_id constrains
     * CUSTOMER recipients only — drivers and laundries are not zoned.
     */
    public function recipientQuery(Broadcast $broadcast): Builder
    {
        $roles = match ($broadcast->audience) {
            'customer' => [UserRole::Customer->value],
            'driver' => [UserRole::Driver->value],
            'laundry' => [UserRole::Laundry->value],
            default => [UserRole::Customer->value, UserRole::Driver->value, UserRole::Laundry->value],
        };

        return User::query()
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->when($broadcast->zone_id !== null, function ($q) use ($broadcast): void {
                $q->where(function ($inner) use ($broadcast): void {
                    $inner->whereHas('addresses', fn ($a) => $a->where('service_zone_id', $broadcast->zone_id))
                        ->orWhereHas('roles', fn ($r) => $r->whereIn('name', [
                            UserRole::Driver->value,
                            UserRole::Laundry->value,
                        ]));
                });
            });
    }

    public function recipientCount(Broadcast $broadcast): int
    {
        return $this->recipientQuery($broadcast)->count();
    }
}
