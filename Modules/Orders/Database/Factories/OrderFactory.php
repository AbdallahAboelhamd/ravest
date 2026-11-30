<?php

namespace Modules\Orders\Database\Factories;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Laundry;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Models\Order;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'customer_id' => User::factory(),
            'laundry_id' => Laundry::factory(),
            'status' => OrderStatus::PendingPayment,
            'pickup_address_snapshot' => [],
            'delivery_address_snapshot' => [],
            'is_urgent' => false,
            'platform_fee' => '3.00',
            'cash_amount_due' => '0.00',
            'estimated_total' => '0.00',
            'items_subtotal' => '0.00',
            'extras_total' => '0.00',
            'pickup_fee' => '0.00',
            'delivery_fee' => '0.00',
            'extra_fee' => '0.00',
            'offer_discount' => '0.00',
            'points_discount' => '0.00',
            'total' => '0.00',
            'payment_status' => OrderPaymentStatus::Pending,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
