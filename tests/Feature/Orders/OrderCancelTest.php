<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Artisan;
use Modules\Orders\Models\Order;

class OrderCancelTest extends OrderTestCase
{
    public function test_customer_cancels_own_order_in_allowed_state(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::AwaitingLaundryAccept,
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'changed my mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_customer_cannot_cancel_after_pickup_transit(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::PickupInTransit,
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$order->id}/cancel")
            ->assertConflict();

        $this->assertSame(OrderStatus::PickupInTransit, $order->fresh()->status);
    }

    public function test_cannot_cancel_another_customers_order(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $other = $this->userWithRole(UserRole::Customer);
        $order = Order::factory()->create(['customer_id' => $other->id]);

        $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$order->id}/cancel")
            ->assertForbidden();
    }

    public function test_expire_command_cancels_stale_unpaid_and_unaccepted_orders(): void
    {
        Order::factory()->create([
            'status' => OrderStatus::PendingPayment,
            'created_at' => now()->subMinutes(20),
        ]);
        Order::factory()->create([
            'status' => OrderStatus::AwaitingLaundryAccept,
            'status_changed_at' => now()->subMinutes(20),
        ]);
        // Fresh orders must survive.
        Order::factory()->create(['status' => OrderStatus::PendingPayment]);

        Artisan::call('orders:expire-stale');

        $this->assertSame(2, Order::where('status', OrderStatus::Cancelled)->count());
        $this->assertSame(1, Order::where('status', OrderStatus::PendingPayment)->count());
    }
}
