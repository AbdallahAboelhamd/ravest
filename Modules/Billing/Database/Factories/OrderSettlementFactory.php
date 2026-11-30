<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\OrderSettlement;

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
            'platform_fee_collected' => null,
            'cash_amount_due' => null,
            'cash_collected' => null,
            'cash_handed_to_laundry' => null,
            'laundry_price' => null,
            'pickup_trip_fee_paid' => null,
            'delivery_trip_fee_paid' => null,
            'points_discount_borne_by_platform' => '0.00',
            'platform_net' => null,
        ];
    }

    public function settled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'settled',
            'settled_at' => now(),
            // Cash model v0.2: platform_net = platform_fee_collected.
            'platform_fee_collected' => '3.00',
            'cash_amount_due' => '70.00',
            'cash_collected' => '70.00',
            'cash_handed_to_laundry' => '60.00',
            'laundry_price' => '60.00',
            'pickup_trip_fee_paid' => '5.00',
            'delivery_trip_fee_paid' => '5.00',
            'platform_net' => '3.00',
        ]);
    }

    public function reversed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'reversed',
        ]);
    }
}
