<?php

namespace Modules\Engagement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Engagement\Enums\PointTransactionReason;
use Modules\Engagement\Models\PointTransaction;

/**
 * @extends Factory<PointTransaction>
 */
class PointTransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'points' => 100,
            'reason' => PointTransactionReason::ReferralUse,
            'reference_type' => 'referral',
            'reference_id' => fake()->numberBetween(1, 1000000),
            'balance_after' => 100,
            'expires_at' => null,
        ];
    }

    public function redemption(): static
    {
        return $this->state(fn (array $attributes) => [
            'points' => -100,
            'reason' => PointTransactionReason::OrderDiscount,
            'reference_type' => 'order',
            'balance_after' => 0,
        ]);
    }
}
