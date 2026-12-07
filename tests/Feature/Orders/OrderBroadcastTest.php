<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Events\DriverLocationUpdated;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Services\DriverOperationsService;
use Modules\Orders\Events\OrderStatusChanged;
use Modules\Orders\Models\Order;

class OrderBroadcastTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        // Channel definitions bind to the driver resolved at registration
        // time — re-register them against the reverb driver for these tests.
        require base_path('routes/channels.php');
    }

    public function test_customer_can_authorize_own_order_channel(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs($customer)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-order.{$order->id}",
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_stranger_cannot_authorize_order_channel(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $stranger = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs($stranger)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-order.{$order->id}",
            ])
            ->assertForbidden();
    }

    public function test_laundry_owner_and_assigned_driver_can_authorize(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $order = Order::factory()->create();
        $order->laundry->update(['owner_id' => $owner->id]);

        $this->actingAs($owner)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-order.{$order->id}",
            ])
            ->assertOk();

        $driverUser = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverAssignment::factory()->create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'status' => DriverAssignmentStatus::EnRoute,
        ]);

        $this->actingAs($driverUser)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-order.{$order->id}",
            ])
            ->assertOk();
    }

    public function test_order_status_changed_broadcasts_on_private_order_channel(): void
    {
        $event = new OrderStatusChanged(42, 'created', 'laundry_accepted', 'laundry', 7);

        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-order.42', $channels[0]->name);
        $this->assertSame('OrderStatusChanged', $event->broadcastAs());
        $this->assertSame('laundry_accepted', $event->broadcastWith()['to']);
    }

    public function test_driver_location_hides_coordinates_until_order_is_in_transit(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Washing]);
        $event = new DriverLocationUpdated($order->id, 'pickup', 9, '27.5', '41.5', now()->toIso8601String());

        $payload = $event->broadcastWith();
        $this->assertNull($payload['lat']);
        $this->assertNull($payload['lng']);

        $order->status = OrderStatus::PickupInTransit;
        $order->save();
        $payload = $event->broadcastWith();
        $this->assertSame('27.5', $payload['lat']);
        $this->assertSame('41.5', $payload['lng']);
    }

    public function test_driver_ping_dispatches_location_broadcast(): void
    {
        Event::fake([DriverLocationUpdated::class]);

        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id, 'availability' => 'online']);
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingPickupDriver]);
        DriverAssignment::factory()->create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'leg' => 'pickup',
            'status' => DriverAssignmentStatus::EnRoute,
        ]);

        app(DriverOperationsService::class)->ping($user->id, '27.5000000', '41.5000000');

        Event::assertDispatched(DriverLocationUpdated::class, fn (DriverLocationUpdated $event): bool => $event->orderId === $order->id && $event->leg === 'pickup');
    }

    public function test_driver_with_inactive_assignment_cannot_authorize(): void
    {
        $order = Order::factory()->create();
        $driverUser = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverAssignment::factory()->create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'is_active' => 0,
        ]);

        $this->actingAs($driverUser)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-order.{$order->id}",
            ])
            ->assertForbidden();
    }
}
