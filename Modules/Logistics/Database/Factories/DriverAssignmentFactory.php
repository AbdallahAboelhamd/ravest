<?php

namespace Modules\Logistics\Database\Factories;

use App\Enums\AssignmentLeg;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Enums\AssignedBy;
use Modules\Orders\Models\Order;

/** @extends Factory<DriverAssignment> */
class DriverAssignmentFactory extends Factory
{
    protected $model = DriverAssignment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'driver_id' => Driver::factory(),
            'leg' => AssignmentLeg::Pickup,
            'status' => DriverAssignmentStatus::Assigned,
            'is_active' => 1,
            'assigned_by' => AssignedBy::Auto,
            'assigned_at' => now(),
            'trip_fee_snapshot' => '5.00',
        ];
    }
}
