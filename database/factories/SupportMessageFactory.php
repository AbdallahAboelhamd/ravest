<?php

namespace Database\Factories;

use App\Models\SupportMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportMessage>
 */
class SupportMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sender_type' => 'user',
            'sender_id' => fake()->numberBetween(1, 1000000),
            'message' => fake()->paragraph(),
            'attachments' => null,
        ];
    }

    public function fromAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'sender_type' => 'admin',
        ]);
    }
}
