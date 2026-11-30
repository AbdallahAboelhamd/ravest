<?php

namespace Modules\Admin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Admin\Models\PolicyAcceptance;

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
