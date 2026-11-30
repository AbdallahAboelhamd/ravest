<?php

namespace Database\Factories;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Complaint>
 */
class ComplaintFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category' => fake()->randomElement(['damage', 'loss', 'delay', 'service']),
            'description' => fake()->paragraph(),
            'status' => ComplaintStatus::Pending,
            'resolution' => null,
            'liability' => null,
            'refund_payment_id' => null,
            'resolved_at' => null,
            'resolved_by' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ComplaintStatus::Resolved,
            'resolution' => fake()->sentence(),
            'liability' => fake()->randomElement(['laundry', 'driver', 'platform', 'none']),
            'resolved_at' => now(),
        ]);
    }
}
