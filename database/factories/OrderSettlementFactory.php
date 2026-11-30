<?php

namespace Database\Factories;

use App\Models\OrderSettlement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderSettlement>
 */
class OrderSettlementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'status' => 'pending',
            'settled_at' => null,
            'laundry_gross' => '100.00',
            'commission_rate_snapshot' => '15.00',
            'commission_type_snapshot' => 'percent',
            'platform_commission' => '15.00',
            'laundry_net' => '85.00',
            'driver_pickup_earned' => '10.00',
            'driver_delivery_earned' => '10.00',
            'points_discount_borne_by_platform' => '0.00',
            'platform_net' => '0.00',
        ];
    }

    public function settled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'settled',
            'settled_at' => now(),
        ]);
    }

    public function reversed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'reversed',
        ]);
    }
}
