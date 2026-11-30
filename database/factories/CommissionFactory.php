<?php

namespace Database\Factories;

use App\Enums\CommissionScope;
use App\Enums\CommissionType;
use App\Models\Commission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Commission>
 */
class CommissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'scope' => CommissionScope::Global,
            'type' => CommissionType::Percent,
            'value' => '15.00',
            'category_id' => null,
            'laundry_id' => null,
            'effective_from' => now()->subDay(),
            'effective_to' => null,
            'is_active' => true,
        ];
    }

    public function fixed(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CommissionType::Fixed,
            'value' => '5.00',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'effective_from' => now()->subDays(10),
            'effective_to' => now()->subDay(),
        ]);
    }
}
