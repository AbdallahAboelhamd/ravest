<?php

namespace Modules\Notifications\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notifications\Models\Notification;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->sentence();

        return [
            'type' => 'order.status_changed',
            'title_ar' => $title,
            'title_en' => $title,
            'body_ar' => fake()->sentence(),
            'body_en' => fake()->sentence(),
            'data' => [],
            'read_at' => null,
        ];
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes) => [
            'read_at' => now(),
        ]);
    }
}
