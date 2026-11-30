<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryExtra;

/** @extends Factory<LaundryExtra> */
class LaundryExtraFactory extends Factory
{
    protected $model = LaundryExtra::class;

    public function definition(): array
    {
        return [
            'laundry_id' => Laundry::factory(),
            'name_ar' => fake()->word(),
            'name_en' => fake()->word(),
            'price' => fake()->randomElement(['5.00', '10.00', '15.00', '20.00']),
            'pricing_unit' => 'per_order',
            'is_active' => true,
        ];
    }
}
