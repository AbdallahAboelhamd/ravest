<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Enums\WalletTransactionType;
use Modules\Billing\Models\WalletTransaction;

/**
 * @extends Factory<WalletTransaction>
 */
class WalletTransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'payment_id' => null,
            'amount' => fake()->randomFloat(2, 5, 200),
            'type' => WalletTransactionType::Credit,
            'reason' => WalletTransactionReason::Settlement,
            'reference_type' => 'order',
            'reference_id' => fake()->numberBetween(1, 1000000),
            'balance_after' => fake()->randomFloat(2, 5, 200),
            'available_at' => now(),
        ];
    }
}
