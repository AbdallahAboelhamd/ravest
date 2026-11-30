<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\GarmentType;

/** @extends Factory<GarmentType> */
class GarmentTypeFactory extends Factory
{
    protected $model = GarmentType::class;

    public function definition(): array
    {
        return [
            'name_ar' => fake()->unique()->word(),
            'name_en' => fake()->unique()->word(),
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }
}
