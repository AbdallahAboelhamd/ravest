<?php

namespace Modules\Logistics\Database\Factories;

use App\Enums\AssignmentLeg;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Orders\Models\Order;

/** @extends Factory<DriverJobOffer> */
class DriverJobOfferFactory extends Factory
{
    protected $model = DriverJobOffer::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'driver_id' => Driver::factory(),
            'leg' => AssignmentLeg::Pickup,
            'status' => DriverJobOfferStatus::Sent,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(5),
        ];
    }
}
