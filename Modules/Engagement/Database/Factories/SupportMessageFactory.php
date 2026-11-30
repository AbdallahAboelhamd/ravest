<?php

namespace Modules\Engagement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Engagement\Models\SupportMessage;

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
