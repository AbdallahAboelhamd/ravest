<?php

namespace Modules\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Enums\InvoiceStatus;
use Modules\Billing\Enums\InvoiceType;
use Modules\Billing\Models\Invoice;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => InvoiceType::Customer,
            'invoice_number' => 'INV-'.fake()->unique()->numberBetween(1, 9999999),
            'subtotal' => '100.00',
            'vat_amount' => null,
            'total' => '100.00',
            'status' => InvoiceStatus::Issued,
            'issued_at' => now(),
            'paid_at' => null,
            'zatca_uuid' => null,
            'zatca_qr' => null,
            'metadata' => null,
        ];
    }

    public function laundryCommission(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => InvoiceType::LaundryCommission,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InvoiceStatus::Paid,
            'paid_at' => now(),
        ]);
    }
}
