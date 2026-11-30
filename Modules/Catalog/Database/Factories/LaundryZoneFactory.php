<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryZone;
use Modules\Catalog\Models\ServiceZone;

/** @extends Factory<LaundryZone> */
class LaundryZoneFactory extends Factory
{
    protected $model = LaundryZone::class;

    public function definition(): array
    {
        return [
            'laundry_id' => Laundry::factory(),
            'service_zone_id' => ServiceZone::factory(),
            'extra_fee' => 0,
        ];
    }
}
