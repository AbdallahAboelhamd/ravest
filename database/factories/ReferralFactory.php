<?php

namespace Database\Factories;

use App\Enums\ReferralStatus;
use App\Models\Referral;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Referral>
 */
class ReferralFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => null,
            'status' => ReferralStatus::Pending,
            'rewarded_at' => null,
        ];
    }

    public function rewarded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReferralStatus::Rewarded,
            'rewarded_at' => now(),
        ]);
    }
}
