<?php

namespace Database\Factories;

use App\Enums\WalletTransactionReason;
use App\Enums\WalletTransactionType;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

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
