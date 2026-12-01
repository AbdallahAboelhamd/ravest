<?php

namespace Modules\LaundryOps\Providers;

use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Orders\Models\Order;

class LaundryOpsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('laundry-operate-order', function ($user, Order $order): bool {
            if ($order->laundry()->where('owner_id', $user->id)->exists() && $user->hasRole('laundry_owner', 'web')) {
                return true;
            }
            $staff = LaundryStaff::query()->where('laundry_id', $order->laundry_id)->where('user_id', $user->id)->first();

            return $staff !== null && ($staff->permissions === null || in_array('orders.manage', $staff->permissions, true));
        });
        SettingsRegistry::register([
            'price_adjustment.auto_approve_threshold_percent' => ['type' => 'percent', 'min' => 0, 'max' => 100, 'unit' => '%'],
        ], 'laundry_ops');
    }
}
