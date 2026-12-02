<?php

namespace Tests\Feature\Logistics;

use App\Enums\AssignmentLeg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Logistics\Database\Factories\DriverAssignmentFactory;
use Modules\Logistics\Database\Factories\DriverFactory;
use Modules\Logistics\Database\Factories\DriverJobOfferFactory;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Orders\Database\Factories\OrderFactory;
use Tests\TestCase;

class DriverHomeApiTest extends TestCase
{
    use RefreshDatabase;

    private function driverUser(): array
    {
        $user = User::factory()->create();
        $driver = DriverFactory::new()->create(['user_id' => $user->id, 'availability' => 'online', 'status' => 'approved', 'rating_avg' => '4.50', 'rating_count' => 10]);

        return [$user, $driver];
    }

    public function test_guest_cannot_access_driver_home_endpoints(): void
    {
        $this->getJson('/api/v1/driver/stats')->assertUnauthorized();
        $this->getJson('/api/v1/driver/assignments')->assertUnauthorized();
    }

    public function test_stats_returns_home_screen_numbers(): void
    {
        [$user, $driver] = $this->driverUser();
        $order = OrderFactory::new()->create(['laundry_id' => LaundryFactory::new()->create(['status' => 'approved'])->id]);

        $order2 = OrderFactory::new()->create(['laundry_id' => $order->laundry_id]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(), 'trip_fee_snapshot' => '5.00',
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order2->id, 'leg' => AssignmentLeg::Delivery,
            'status' => DriverAssignmentStatus::EnRoute,
        ]);
        DriverJobOfferFactory::new()->create([
            'driver_id' => $driver->id, 'status' => 'sent', 'expires_at' => now()->addMinutes(10),
        ]);

        $res = $this->actingAs($user)->getJson('/api/v1/driver/stats')->assertOk();

        $res->assertJsonPath('data.availability', 'online')
            ->assertJsonPath('data.rating_avg', '4.50')
            ->assertJsonPath('data.rating_count', 10)
            ->assertJsonPath('data.completed_orders', 1)
            ->assertJsonPath('data.active_assignments', 1)
            ->assertJsonPath('data.available_offers', 1)
            ->assertJsonPath('data.today_earnings', '5.00')
            ->assertJsonPath('data.total_earnings', '5.00');
    }

    public function test_stats_ignores_other_drivers_and_uncompleted(): void
    {
        [$user, $driver] = $this->driverUser();
        $other = DriverFactory::new()->create();
        $order = OrderFactory::new()->create();
        $order2 = OrderFactory::new()->create();

        DriverAssignmentFactory::new()->create([
            'driver_id' => $other->id, 'order_id' => $order->id,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(), 'trip_fee_snapshot' => '99.00',
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order2->id,
            'status' => DriverAssignmentStatus::Assigned,
        ]);

        $this->actingAs($user)->getJson('/api/v1/driver/stats')
            ->assertOk()
            ->assertJsonPath('data.completed_orders', 0)
            ->assertJsonPath('data.today_earnings', '0.00')
            ->assertJsonPath('data.total_earnings', '0.00');
    }

    public function test_assignments_active_scope_lists_only_active(): void
    {
        [$user, $driver] = $this->driverUser();
        $order = OrderFactory::new()->create();

        $active = DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id,
            'status' => DriverAssignmentStatus::EnRoute,
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id, 'leg' => AssignmentLeg::Delivery,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(),
        ]);

        $res = $this->actingAs($user)->getJson('/api/v1/driver/assignments?scope=active')->assertOk();

        $this->assertCount(1, $res->json('data'));
        $res->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.order.order_number', $order->order_number);
    }

    public function test_assignments_completed_scope_lists_only_completed(): void
    {
        [$user, $driver] = $this->driverUser();
        $order = OrderFactory::new()->create();
        $order2 = OrderFactory::new()->create();

        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(),
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order2->id,
            'status' => DriverAssignmentStatus::EnRoute,
        ]);

        $res = $this->actingAs($user)->getJson('/api/v1/driver/assignments?scope=completed')->assertOk();

        $this->assertCount(1, $res->json('data'));
        $res->assertJsonPath('data.0.status', 'completed');
    }

    public function test_assignments_lists_all_scoped_to_driver(): void
    {
        [$user, $driver] = $this->driverUser();
        $other = DriverFactory::new()->create();
        $order = OrderFactory::new()->create();
        $order2 = OrderFactory::new()->create();

        DriverAssignmentFactory::new()->create(['driver_id' => $driver->id, 'order_id' => $order->id]);
        DriverAssignmentFactory::new()->create(['driver_id' => $other->id, 'order_id' => $order2->id]);

        $res = $this->actingAs($user)->getJson('/api/v1/driver/assignments')->assertOk();

        $this->assertCount(1, $res->json('data'));
        $this->assertSame($driver->id, $res->json('data.0.driver_id'));
    }

    public function test_earnings_returns_balance_breakdown_average_and_recent(): void
    {
        [$user, $driver] = $this->driverUser();
        $order = OrderFactory::new()->create();
        $order2 = OrderFactory::new()->create();
        $old = OrderFactory::new()->create();

        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(), 'trip_fee_snapshot' => '8.00',
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id, 'leg' => AssignmentLeg::Delivery,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now(), 'trip_fee_snapshot' => '12.00',
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $order2->id,
            'status' => DriverAssignmentStatus::Completed, 'completed_at' => now()->subDays(40), 'trip_fee_snapshot' => '10.00',
        ]);
        DriverAssignmentFactory::new()->create([
            'driver_id' => $driver->id, 'order_id' => $old->id,
            'status' => DriverAssignmentStatus::Assigned,
        ]);

        $res = $this->actingAs($user)->getJson('/api/v1/driver/earnings')->assertOk();

        $res->assertJsonPath('data.balance_available', '30.00')
            ->assertJsonPath('data.earnings.today', '20.00')
            ->assertJsonPath('data.earnings.week', '20.00')
            ->assertJsonPath('data.earnings.month', '20.00')
            ->assertJsonPath('data.earnings.total', '30.00')
            ->assertJsonPath('data.avg_trip_fare', '10.00')
            ->assertJsonPath('data.completed_orders', 2)
            ->assertJsonCount(3, 'data.recent_transactions');
        $this->assertSame('12.00', $res->json('data.recent_transactions.0.amount'));
        $this->assertSame($order->order_number, $res->json('data.recent_transactions.0.order_number'));
    }

    public function test_earnings_empty_for_driver_without_completed_legs(): void
    {
        [$user] = $this->driverUser();

        $this->actingAs($user)->getJson('/api/v1/driver/earnings')
            ->assertOk()
            ->assertJsonPath('data.balance_available', '0.00')
            ->assertJsonPath('data.avg_trip_fare', '0.00')
            ->assertJsonPath('data.completed_orders', 0)
            ->assertJsonCount(0, 'data.recent_transactions');
    }
}
