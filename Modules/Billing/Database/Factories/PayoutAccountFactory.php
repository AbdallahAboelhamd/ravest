<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\PayoutAccountType;
use Modules\Billing\Models\PayoutAccount;

/**
 * @extends Factory<PayoutAccount>
 */
class PayoutAccountFactory extends Factory
{
    public function definition(): array
    {
        $iban = 'SA'.fake()->numerify('######################');

        return [
            'owner_type' => 'laundry',
            'owner_id' => fake()->unique()->numberBetween(1, 1000000),
            'type' => PayoutAccountType::Iban,
            'account_number' => $iban,
            'bank_name' => fake()->randomElement(['NCB', 'Al Rajhi', 'SNB']),
            'account_holder_name' => fake()->name(),
            'iban_last4' => substr($iban, -4),
            'iban_hash' => hash('sha256', $iban),
            'currency' => 'SAR',
            'is_default' => true,
            'is_verified' => false,
            'verified_at' => null,
            'verified_by' => null,
            'is_current' => 1,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_verified' => true,
            'verified_at' => now(),
        ]);
    }
}
