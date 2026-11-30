<?php

namespace Modules\Engagement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Engagement\Enums\ReferralStatus;
use Modules\Engagement\Models\Referral;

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
