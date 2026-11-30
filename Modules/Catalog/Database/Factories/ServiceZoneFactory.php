<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\ServiceZone;

/** @extends Factory<ServiceZone> */
class ServiceZoneFactory extends Factory
{
    protected $model = ServiceZone::class;

    public function definition(): array
    {
        return [
            'city' => 'حائل',
            'district' => fake()->unique()->streetName(),
            'center_lat' => fake()->latitude(27.4, 27.7),
            'center_lng' => fake()->longitude(41.5, 41.9),
            'radius_km' => '5.00',
            'pickup_fee' => '5.00',
            'delivery_fee' => '5.00',
            'is_active' => true,
        ];
    }
}
