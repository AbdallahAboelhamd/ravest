<?php

namespace Tests\Feature\Orders;

use App\Enums\AssignmentLeg;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverLocation;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderStatusHistory;

class OrderTrackingTest extends OrderTestCase
{
    public function test_customer_lists_only_own_orders(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $other = $this->userWithRole(UserRole::Customer);

        Order::factory()->create(['customer_id' => $customer->id]);
        Order::factory()->create(['customer_id' => $other->id]);

        $response = $this->actingAs($customer)->getJson('/api/v1/customer/orders');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_show_returns_order_with_status_history(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $customer->id, 'status' => OrderStatus::Washing]);
        OrderStatusHistory::create([
            'order_id' => $order->id, 'from_status' => 'picked_up', 'to_status' => 'washing',
            'actor_role' => 'laundry_staff', 'note' => null,
        ]);

        $response = $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$order->id}");

        $response->assertOk()
            ->assertJsonPath('data.status', 'washing')
            ->assertJsonPath('data.status_history.0.to_status', 'washing');
    }

    public function test_show_forbidden_for_another_customers_order(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $other = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $other->id]);

        $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$order->id}")->assertForbidden();
    }

    public function test_tracking_exposes_driver_location_only_during_transit(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $driverUser = $this->userWithRole(UserRole::Driver);
        $order = Order::factory()->create(['customer_id' => $customer->id, 'status' => OrderStatus::OutForDelivery]);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        $assignment = DriverAssignment::factory()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id,
            'leg' => AssignmentLeg::Delivery, 'status' => DriverAssignmentStatus::EnRoute, 'is_active' => 1,
        ]);
        DriverLocation::create([
            'driver_id' => $driver->id, 'driver_assignment_id' => $assignment->id,
            'lat' => 27.5000, 'lng' => 41.7000, 'recorded_at' => now(),
        ]);

        $response = $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$order->id}/tracking");

        $response->assertOk()
            ->assertJsonPath('data.active_leg.leg', 'delivery')
            ->assertJsonPath('data.active_leg.driver.name', $driverUser->name)
            ->assertJsonPath('data.active_leg.location.lat', 27.5);
    }

    public function test_tracking_hides_location_when_order_not_in_transit(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $driverUser = $this->userWithRole(UserRole::Driver);
        // Order is washing — driver assignment may exist but location must stay hidden.
        $order = Order::factory()->create(['customer_id' => $customer->id, 'status' => OrderStatus::Washing]);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        $assignment = DriverAssignment::factory()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id,
            'leg' => AssignmentLeg::Pickup, 'status' => DriverAssignmentStatus::EnRoute, 'is_active' => 1,
        ]);
        DriverLocation::create([
            'driver_id' => $driver->id, 'driver_assignment_id' => $assignment->id,
            'lat' => 27.5, 'lng' => 41.7, 'recorded_at' => now(),
        ]);

        $response = $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$order->id}/tracking");

        $response->assertOk()
            ->assertJsonPath('data.active_leg.location', null);
    }

    public function test_tracking_null_leg_without_active_assignment(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $customer->id, 'status' => OrderStatus::AwaitingLaundryAccept]);

        $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.active_leg', null)
            ->assertJsonPath('data.is_terminal', false);
    }
}
