<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\PaymentWebhookEvent;

/**
 * @extends Factory<PaymentWebhookEvent>
 */
class PaymentWebhookEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'gateway' => 'fake',
            'event_id' => fake()->unique()->uuid(),
            'payload' => [],
            'received_at' => now(),
            'processed_at' => null,
            'status' => 'pending',
        ];
    }

    public function processed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'processed',
            'processed_at' => now(),
        ]);
    }
}
