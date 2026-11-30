<?php

namespace Modules\LaundryOps\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\LaundryOps\Models\LaundryOrderNote;
use Modules\Orders\Models\Order;

/** @extends Factory<LaundryOrderNote> */
class LaundryOrderNoteFactory extends Factory
{
    protected $model = LaundryOrderNote::class;

    public function definition(): array
    {
        return ['order_id' => Order::factory(), 'note' => fake()->sentence()];
    }
}
