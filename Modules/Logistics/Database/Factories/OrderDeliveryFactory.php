<?php

namespace Modules\Logistics\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Models\OrderDelivery;
use Modules\Orders\Models\Order;

/** @extends Factory<OrderDelivery> */
class OrderDeliveryFactory extends Factory
{
    protected $model = OrderDelivery::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'code_attempts' => 0,
            'photos' => [],
        ];
    }
}
