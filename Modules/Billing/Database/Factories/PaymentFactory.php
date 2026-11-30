<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;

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
            // Cash model v0.2: payments carry the platform fee only (default 3 SAR).
            'amount' => '3.00',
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
