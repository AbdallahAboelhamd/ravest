<?php

namespace Tests\Feature\Orders;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Support\Actor;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Events\OrderStatusChanged;
use Modules\Orders\Exceptions\InvalidOrderTransition;
use Modules\Orders\Exceptions\OrderCancellationNotAllowed;
use Modules\Orders\Models\Order;

class OrderStateMachineTest extends OrderTestCase
{
    public function test_system_transition_updates_status_history_and_dispatches_event(): void
    {
        $order = Order::factory()->create();
        Event::fake([OrderStatusChanged::class]);

        $updated = app(OrderStateMachine::class)->transition($order->id, OrderStatus::Created, Actor::system());

        $this->assertSame(OrderStatus::Created, $updated->status);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $order->id, 'from_status' => 'pending_payment',
            'to_status' => 'created', 'actor_role' => 'system',
        ]);
        Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $event): bool => $event->orderId === $order->id && $event->to === 'created');
    }

    public function test_customer_cancellation_after_pickup_returns_conflict(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->for($customer, 'customer')->create(['status' => OrderStatus::PickupInTransit]);

        try {
            app(OrderStateMachine::class)->cancel($order->id, Actor::customer($customer->id), 'changed mind');
            $this->fail('Expected cancellation to be rejected.');
        } catch (OrderCancellationNotAllowed $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pickup_in_transit']);
    }

    public function test_invalid_transition_returns_unprocessable_status(): void
    {
        $order = Order::factory()->create();

        try {
            app(OrderStateMachine::class)->transition($order->id, OrderStatus::Delivered, Actor::system());
            $this->fail('Expected transition to be rejected.');
        } catch (InvalidOrderTransition $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }
}
