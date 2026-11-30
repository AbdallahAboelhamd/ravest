<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\Service;

/** @extends Factory<Service> */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'laundry_id' => Laundry::factory(),
            'category_id' => Category::factory(),
            'name_ar' => fake()->word(),
            'name_en' => fake()->word(),
            'unit' => 'piece',
            'min_order_amount' => 0,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
