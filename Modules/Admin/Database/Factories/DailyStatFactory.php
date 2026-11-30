<?php

namespace Modules\Admin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Admin\Enums\DailyStatsScope;
use Modules\Admin\Models\DailyStat;

/**
 * @extends Factory<DailyStat>
 */
class DailyStatFactory extends Factory
{
    public function definition(): array
    {
        return [
            'date' => fake()->unique()->dateTimeBetween('-30 days')->format('Y-m-d'),
            'scope' => DailyStatsScope::Platform,
            'scope_id' => null,
            'orders_count' => fake()->numberBetween(0, 500),
            'completed_count' => fake()->numberBetween(0, 400),
            'cancelled_count' => fake()->numberBetween(0, 100),
            'cash_gmv' => fake()->randomFloat(2, 0, 50000),
            'platform_fees' => fake()->randomFloat(2, 0, 5000),
            'cash_collected' => fake()->randomFloat(2, 0, 50000),
        ];
    }
}
