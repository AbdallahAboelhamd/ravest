<?php

namespace Database\Factories;

use App\Models\PolicyAcceptance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PolicyAcceptance>
 */
class PolicyAcceptanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'accepted_at' => now(),
            'ip' => fake()->ipv4(),
        ];
    }
}
