<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\CommissionScope;
use Modules\Billing\Enums\CommissionType;
use Modules\Billing\Models\Commission;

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
