<?php

namespace Modules\Logistics\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Models\OrderPickup;
use Modules\Orders\Models\Order;

/** @extends Factory<OrderPickup> */
class OrderPickupFactory extends Factory
{
    protected $model = OrderPickup::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'code_attempts' => 0,
            'photos' => [],
        ];
    }
}
