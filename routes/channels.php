<?php

use App\Enums\UserRole;
use Illuminate\Support\Facades\Broadcast;
use Modules\Logistics\Models\Driver;
use Modules\Orders\Models\Order;

/*
 * Private channel `order.{id}` — order tracking feed (status changes +
 * driver location). Authorized parties: the customer, the laundry owner,
 * laundry staff of that laundry, the currently assigned driver, and admins.
 */
Broadcast::channel('order.{orderId}', function ($user, string $orderId) {
    $order = Order::query()->with('laundry')->find($orderId);

    if ($order === null) {
        return false;
    }

    if ((int) $order->customer_id === (int) $user->id) {
        return true;
    }

    if ($order->laundry !== null) {
        if ((int) $order->laundry->owner_id === (int) $user->id
            && $user->hasRole(UserRole::LaundryOwner->value, 'web')) {
            return true;
        }

        $isStaff = $order->laundry->staff()
            ->where('user_id', $user->id)
            ->exists()
            && $user->hasRole(UserRole::LaundryStaff->value, 'web');

        if ($isStaff) {
            return true;
        }
    }

    $isAssignedDriver = Driver::query()
        ->where('user_id', $user->id)
        ->whereHas('assignments', fn ($query) => $query->where('order_id', $order->id))
        ->exists();

    if ($isAssignedDriver) {
        return true;
    }

    return $user->hasRole(UserRole::Admin->value, 'web')
        || $user->hasRole(UserRole::AdminStaff->value, 'web');
});
