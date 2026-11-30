<?php

namespace Modules\LaundryOps\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\LaundryOps\Models\LaundryCycle;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Models\Order;

/** @extends Factory<LaundryCycle> */
class LaundryCycleFactory extends Factory
{
    protected $model = LaundryCycle::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'stage' => LaundryCycleStage::Received,
            'started_at' => now(),
        ];
    }
}
