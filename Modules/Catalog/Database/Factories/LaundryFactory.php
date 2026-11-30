<?php

namespace Modules\Catalog\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Laundry;

/** @extends Factory<Laundry> */
class LaundryFactory extends Factory
{
    protected $model = Laundry::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'owner_id' => User::factory(),
            'name_ar' => $name,
            'name_en' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 999999),
            'address_line' => fake()->streetAddress(),
            'lat' => fake()->latitude(27.4, 27.7),
            'lng' => fake()->longitude(41.5, 41.9),
            'working_hours' => [],
            'is_open' => false,
            'status' => 'pending',
            'rating_avg' => 0,
            'rating_count' => 0,
        ];
    }
}
