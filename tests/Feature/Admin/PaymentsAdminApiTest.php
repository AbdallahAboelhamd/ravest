<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use Modules\Orders\Models\Order;

class PaymentsAdminApiTest extends AdminTestCase
{
    public function test_payments_index_filters_and_searches_gateway_ref(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'payments.view');
        $order = Order::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'gateway_ref' => 'gw-ref-abc123',
        ]);
        Payment::factory()->create(['status' => PaymentStatus::Pending]);

        $this->actingAs($viewer)->getJson('/api/v1/admin/payments')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($viewer)->getJson('/api/v1/admin/payments?status=paid')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payment->id);

        $this->actingAs($viewer)->getJson('/api/v1/admin/payments?q=abc123')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.gateway_ref', 'gw-ref-abc123');

        $this->actingAs($this->userWithRole(UserRole::Customer))
            ->getJson('/api/v1/admin/payments')->assertForbidden();
    }

    public function test_payment_show_returns_gateway_ref_and_order_context(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'payments.view');
        $order = Order::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'gateway_ref' => 'gw-show-1',
        ]);

        $this->actingAs($viewer)->getJson("/api/v1/admin/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('data.gateway_ref', 'gw-show-1')
            ->assertJsonPath('data.order.order_number', $order->order_number)
            ->assertJsonStructure(['data' => ['order' => ['customer', 'laundry']]]);
    }

    public function test_webhook_events_list_and_status_filter(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'payments.view');
        PaymentWebhookEvent::factory()->create(['status' => 'failed', 'gateway' => 'fake']);
        PaymentWebhookEvent::factory()->create(['status' => 'processed', 'gateway' => 'fake']);

        $this->actingAs($viewer)->getJson('/api/v1/admin/webhook-events')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($viewer)->getJson('/api/v1/admin/webhook-events?status=failed')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'failed');
    }

    public function test_replay_reprocesses_failed_webhook_and_confirms_payment(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'webhooks.replay');
        $order = Order::factory()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
        ]);

        $event = PaymentWebhookEvent::factory()->create([
            'gateway' => 'fake',
            'event_id' => 'evt-replay-1',
            'status' => 'failed',
            'payload' => [
                'event_id' => 'evt-replay-1',
                'type' => 'charge.succeeded',
                'payment_id' => $payment->id,
            ],
        ]);

        $this->actingAs($admin)->postJson("/api/v1/admin/webhook-events/{$event->id}/replay")
            ->assertOk()->assertJsonPath('data.status', 'processed');

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame('processed', $event->fresh()->status);
        $this->assertNotNull($event->fresh()->processed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_webhook.replayed', 'subject_id' => $event->id]);
    }

    public function test_replay_rejects_already_processed_event(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'webhooks.replay');
        $event = PaymentWebhookEvent::factory()->create(['status' => 'processed', 'gateway' => 'fake']);

        $this->actingAs($admin)->postJson("/api/v1/admin/webhook-events/{$event->id}/replay")
            ->assertStatus(409);
    }

    public function test_replay_requires_admin_role(): void
    {
        // The admin role holds every seeded permission; a non-admin is denied.
        $customer = $this->userWithRole(UserRole::Customer);
        $event = PaymentWebhookEvent::factory()->create(['status' => 'failed', 'gateway' => 'fake']);

        $this->actingAs($customer)->postJson("/api/v1/admin/webhook-events/{$event->id}/replay")
            ->assertForbidden();
    }
}
