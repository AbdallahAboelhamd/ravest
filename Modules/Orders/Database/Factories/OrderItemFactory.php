<?php

namespace Modules\Orders\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Service;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderItem;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'service_id' => Service::factory(),
            'garment_type_id' => GarmentType::factory(),
            'name_ar' => fake()->word(),
            'name_en' => fake()->word(),
            'quantity' => '1.000',
            'unit' => 'piece',
            'unit_price' => '5.00',
            'line_total' => '5.00',
        ];
    }
}
