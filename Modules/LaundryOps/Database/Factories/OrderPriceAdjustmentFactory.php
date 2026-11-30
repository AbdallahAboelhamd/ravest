<?php

namespace Modules\LaundryOps\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Enums\PriceAdjustmentStatus;
use Modules\Orders\Models\Order;

/** @extends Factory<OrderPriceAdjustment> */
class OrderPriceAdjustmentFactory extends Factory
{
    protected $model = OrderPriceAdjustment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'old_total' => '50.00',
            'new_total' => '55.00',
            'reason' => fake()->sentence(),
            'status' => PriceAdjustmentStatus::PendingCustomer,
        ];
    }
}
