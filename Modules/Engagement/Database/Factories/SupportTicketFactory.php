<?php

namespace Modules\Engagement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Engagement\Enums\SupportTicketStatus;
use Modules\Engagement\Models\SupportTicket;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(),
            'category' => fake()->randomElement(['orders', 'payment', 'account']),
            'status' => SupportTicketStatus::Open,
            'priority' => fake()->randomElement(['low', 'medium', 'high', 'urgent']),
            'created_by' => null,
            'resolved_at' => null,
            'resolved_by' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportTicketStatus::Resolved,
            'resolved_at' => now(),
        ]);
    }
}
