<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Enums\PriceAdjustmentStatus;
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

    public function test_stuck_orders_board_flags_orders_past_thresholds(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'orders.view');

        // Stuck: awaiting pickup driver for 30 min (> 15 default).
        $stuck = Order::factory()->create([
            'status' => OrderStatus::AwaitingPickupDriver,
            'status_changed_at' => now()->subMinutes(30),
        ]);
        // Not stuck: same status but fresh.
        Order::factory()->create([
            'status' => OrderStatus::AwaitingPickupDriver,
            'status_changed_at' => now()->subMinutes(5),
        ]);
        // Stuck: washing past estimated_ready_at.
        Order::factory()->create([
            'status' => OrderStatus::Washing,
            'estimated_ready_at' => now()->subHour(),
        ]);
        // Terminal states never appear.
        Order::factory()->create(['status' => OrderStatus::Delivered]);

        $this->actingAs($viewer)->getJson('/api/v1/admin/orders/stuck')
            ->assertOk()
            ->assertJsonCount(2, 'data.orders');

        $reasons = collect($this->actingAs($viewer)->getJson('/api/v1/admin/orders/stuck')->json('data.orders'))
            ->pluck('stuck_reason');
        $this->assertContains('awaiting_driver_assignment', $reasons);
        $this->assertContains('washing_past_estimated_ready', $reasons);
    }

    public function test_stuck_board_lists_pending_price_adjustments(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();
        OrderPriceAdjustment::factory()->create([
            'order_id' => $order->id,
            'status' => PriceAdjustmentStatus::PendingCustomer,
            'created_at' => now()->subHours(30),
        ]);

        $this->actingAs($viewer)->getJson('/api/v1/admin/orders/stuck')
            ->assertOk()
            ->assertJsonCount(1, 'data.pending_price_adjustments')
            ->assertJsonPath('data.pending_price_adjustments.0.order_number', $order->order_number);
    }

    public function test_refund_reason_must_be_valid(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.refund');
        $order = Order::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/refund", [
            'reason' => 'because_i_said_so',
        ])->assertUnprocessable();
    }

    public function test_admin_can_force_transition_a_stuck_order_with_reason(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.force_transition');
        $order = Order::factory()->create(['status' => OrderStatus::Washing]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/transition", [
            'to' => 'ready',
        ])->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/transition", [
            'to' => 'ready', 'reason' => 'Laundry finished but forgot to mark ready',
        ])->assertOk()->assertJsonPath('data.status', 'ready');

        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $order->id, 'from_status' => 'washing', 'to_status' => 'ready',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.force_transition', 'subject_id' => $order->id]);
    }

    public function test_force_transition_blocks_cancelled_target_and_same_status(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.force_transition');
        $order = Order::factory()->create(['status' => OrderStatus::Washing]);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/transition", [
            'to' => 'cancelled', 'reason' => 'test',
        ])->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$order->id}/transition", [
            'to' => 'washing', 'reason' => 'test',
        ])->assertUnprocessable();
    }

    public function test_admin_staff_cannot_force_transition(): void
    {
        // admin_staff has orders.view/cancel/reassign but NOT force_transition.
        $staff = $this->userWithPermission(UserRole::AdminStaff, 'orders.view');
        $order = Order::factory()->create(['status' => OrderStatus::Washing]);

        $this->actingAs($staff)->postJson("/api/v1/admin/orders/{$order->id}/transition", [
            'to' => 'ready', 'reason' => 'test',
        ])->assertForbidden();
    }

    public function test_admin_notes_on_orders_and_users(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();

        $this->actingAs($viewer)->postJson("/api/v1/admin/orders/{$order->id}/notes", [
            'body' => 'Customer called — wants update tomorrow',
        ])->assertCreated()->assertJsonPath('data.body', 'Customer called — wants update tomorrow');

        $this->actingAs($viewer)->getJson("/api/v1/admin/orders/{$order->id}/notes")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.author.id', $viewer->id);

        $this->assertDatabaseHas('admin_notes', ['notable_id' => $order->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_note.created']);

        // Users notes.
        $user = $this->userWithPermission(UserRole::Admin, 'users.view');
        $target = User::factory()->create();
        $this->actingAs($user)->postJson("/api/v1/admin/users/{$target->id}/notes", ['body' => 'Verified ID manually'])
            ->assertCreated();
        $this->actingAs($user)->getJson("/api/v1/admin/users/{$target->id}/notes")
            ->assertOk()->assertJsonCount(1, 'data');
    }
}
