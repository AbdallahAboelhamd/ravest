<?php

namespace Modules\Orders\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderExtra;

/** @extends Factory<OrderExtra> */
class OrderExtraFactory extends Factory
{
    protected $model = OrderExtra::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'laundry_extra_id' => LaundryExtra::factory(),
            'name_ar' => fake()->word(),
            'name_en' => fake()->word(),
            'price' => '5.00',
            'pricing_unit' => 'per_order',
            'quantity' => 1,
        ];
    }
}
