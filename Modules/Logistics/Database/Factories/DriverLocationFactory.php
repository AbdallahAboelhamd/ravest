<?php

namespace Modules\Logistics\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverLocation;

/** @extends Factory<DriverLocation> */
class DriverLocationFactory extends Factory
{
    protected $model = DriverLocation::class;

    public function definition(): array
    {
        return [
            'driver_id' => Driver::factory(),
            'lat' => fake()->latitude(27.4, 27.7),
            'lng' => fake()->longitude(41.5, 41.9),
            'recorded_at' => now(),
        ];
    }
}
