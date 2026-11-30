<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => PaymentType::Charge,
            'gateway' => 'fake',
            'gateway_ref' => fake()->unique()->uuid(),
            'amount' => fake()->randomFloat(2, 10, 500),
            'refunded_amount' => null,
            'currency' => 'SAR',
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
            'refunded_at' => null,
            'failure_reason' => null,
            'metadata' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
            'failure_reason' => 'Gateway declined',
        ]);
    }
}
