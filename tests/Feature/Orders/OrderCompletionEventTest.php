<?php

namespace Tests\Feature\Orders;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Support\Actor;
use Illuminate\Support\Facades\Event;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Events\OrderCompleted;
use Modules\Orders\Models\Order;

class OrderCompletionEventTest extends OrderTestCase
{
    public function test_delivery_transition_emits_order_completed_for_settlement_listener(): void
    {
        $driverUser = $this->userWithRole(UserRole::Driver);
        $order = Order::factory()->create(['status' => OrderStatus::OutForDelivery]);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverAssignment::factory()->create(['order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => 'delivery', 'is_active' => 1]);
        Event::fake([OrderCompleted::class]);

        app(OrderStateMachine::class)->transition($order->id, OrderStatus::Delivered, Actor::driver($driverUser->id));

        $this->assertNotNull($order->fresh()->completed_at);
        Event::assertDispatched(OrderCompleted::class, fn (OrderCompleted $event): bool => $event->orderId === $order->id);
    }
}
