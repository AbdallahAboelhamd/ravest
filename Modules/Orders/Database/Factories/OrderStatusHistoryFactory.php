<?php

namespace Modules\Orders\Database\Factories;

use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderStatusHistory;

/** @extends Factory<OrderStatusHistory> */
class OrderStatusHistoryFactory extends Factory
{
    protected $model = OrderStatusHistory::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'from_status' => null,
            'to_status' => OrderStatus::PendingPayment,
            'actor_role' => ActorRole::System,
            'created_at' => now(),
        ];
    }
}
