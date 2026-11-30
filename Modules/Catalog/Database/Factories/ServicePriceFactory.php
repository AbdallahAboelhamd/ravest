<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;

/** @extends Factory<ServicePrice> */
class ServicePriceFactory extends Factory
{
    protected $model = ServicePrice::class;

    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'garment_type_id' => GarmentType::factory(),
            'price' => fake()->randomElement(['5.00', '10.00', '15.00', '25.00', '50.00']),
            'is_active' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ServicePrice $servicePrice): void {
            $servicePrice->laundry_id = Service::query()->findOrFail($servicePrice->service_id)->laundry_id;
        });
    }
}
