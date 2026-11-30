<?php

namespace Modules\Logistics\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Enums\DriverStatus;
use Modules\Logistics\Enums\DriverVehicleType;
use Modules\Logistics\Models\Driver;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'vehicle_type' => DriverVehicleType::Car,
            'plate_number' => strtoupper(fake()->bothify('???-####')),
            'availability' => 'offline',
            'status' => DriverStatus::Pending,
            'rating_avg' => '0.00',
            'rating_count' => 0,
        ];
    }
}
