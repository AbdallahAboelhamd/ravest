<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Models\Payout;

/**
 * @extends Factory<Payout>
 */
class PayoutFactory extends Factory
{
    public function definition(): array
    {
        return [
            'payout_account_snapshot' => [],
            'payee_type' => 'laundry',
            'payee_id' => fake()->numberBetween(1, 1000000),
            'amount' => fake()->randomFloat(2, 50, 1000),
            'currency' => 'SAR',
            'status' => PayoutStatus::Pending,
            'requested_at' => now(),
            'requested_by' => null,
            'processed_at' => null,
            'processed_by' => null,
            'reference' => null,
            'failure_reason' => null,
            'batch_reference' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PayoutStatus::Paid,
            'processed_at' => now(),
            'reference' => fake()->uuid(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PayoutStatus::Failed,
            'failure_reason' => 'Bank rejected',
        ]);
    }
}
