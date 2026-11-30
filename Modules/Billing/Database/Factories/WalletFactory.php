<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\Wallet;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_type' => 'laundry',
            'owner_id' => fake()->unique()->numberBetween(1, 1000000),
            'pending_balance' => '0.00',
            'available_balance' => '0.00',
            'currency' => 'SAR',
            'last_activity_at' => null,
        ];
    }

    public function platform(): static
    {
        return $this->state(fn (array $attributes) => [
            'owner_type' => 'platform',
            'owner_id' => 0,
        ]);
    }

    public function forDriver(): static
    {
        return $this->state(fn (array $attributes) => [
            'owner_type' => 'driver',
        ]);
    }

    public function forLaundry(): static
    {
        return $this->state(fn (array $attributes) => [
            'owner_type' => 'laundry',
        ]);
    }
}
