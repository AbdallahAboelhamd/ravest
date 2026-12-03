<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;
use Modules\Orders\Models\Order;

class OrdersAdminApiTest extends AdminTestCase
{
    public function test_orders_index_requires_permission_and_lists_with_filters(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create(['status' => OrderStatus::Washing, 'order_number' => 'RV-TEST-0001']);
        Order::factory()->create(['status' => OrderStatus::Delivered]);

        $this->actingAs($viewer)->getJson('/api/v1/admin/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($viewer)->getJson('/api/v1/admin/orders?status=washing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id);

        $this->actingAs($viewer)->getJson('/api/v1/admin/orders?q='.urlencode($order->order_number))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->userWithRole(UserRole::Customer))
            ->getJson('/api/v1/admin/orders')->assertForbidden();
    }

    public function test_order_show_returns_detail_with_payments_and_history(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create(['status' => OrderStatus::Delivered]);
        Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
        ]);

        $this->actingAs($viewer)->getJson("/api/v1/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.order_number', $order->order_number)
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.gateway_ref', fn ($v) => is_string($v));
    }

    public function test_admin_can_cancel_order_with_reason(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.cancel');
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingLaundryAccept]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/cancel", [
            'reason' => 'Customer requested via support',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('Customer requested via support', $order->cancel_reason);
        $this->assertSame('admin', $order->cancelled_by_role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.admin_cancelled', 'subject_id' => $order->id]);
    }

    public function test_admin_cannot_cancel_final_state_order(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.cancel');
        $order = Order::factory()->create(['status' => OrderStatus::Delivered]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/cancel", [
            'reason' => 'too late',
        ])->assertStatus(409);

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_admin_cancel_requires_reason(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.cancel');
        $order = Order::factory()->create(['status' => OrderStatus::Created]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/cancel", [])
            ->assertUnprocessable();
    }

    public function test_admin_refund_executes_against_paid_platform_fee(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.refund');
        $order = Order::factory()->create(['status' => OrderStatus::Delivered]);
        $parent = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
        ]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/refund", [
            'reason' => 'complaint',
        ])->assertStatus(202)->assertJsonPath('data.refund_amount', '3.00');

        // QUEUE_CONNECTION=sync → the refund job already executed.
        $this->assertSame('3.00', (string) $parent->fresh()->refunded_amount);
        $this->assertSame(1, Payment::query()->where('type', PaymentType::Refund)->where('order_id', $order->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.refund_requested', 'subject_id' => $order->id]);
    }

    public function test_admin_refund_partial_amount(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.refund');
        $order = Order::factory()->create();
        $parent = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'amount' => '3.00',
        ]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/refund", [
            'amount' => '1.50',
            'reason' => 'price_adjustment',
        ])->assertStatus(202)->assertJsonPath('data.refund_amount', '1.50');

        $this->assertSame('1.50', (string) $parent->fresh()->refunded_amount);
    }

    public function test_admin_refund_rejects_over_refund_and_missing_charge(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.refund');
        $order = Order::factory()->create();
        Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'amount' => '3.00',
        ]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/refund", [
            'amount' => '99.00',
            'reason' => 'other',
        ])->assertUnprocessable();

        $noPayment = Order::factory()->create();
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$noPayment->id}/refund", [
            'reason' => 'other',
        ])->assertUnprocessable();
    }

    public function test_refund_reason_must_be_valid(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.refund');
        $order = Order::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/refund", [
            'reason' => 'because_i_said_so',
        ])->assertUnprocessable();
    }
}
