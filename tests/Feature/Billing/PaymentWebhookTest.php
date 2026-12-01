<?php

namespace Tests\Feature\Billing;

use App\Contracts\PaymentGateway;
use App\Support\Fakes\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use Modules\Orders\Database\Factories\OrderFactory;
use Tests\Support\NonVerifyingGateway;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.gateways.nonverifying', NonVerifyingGateway::class);
    }

    public function test_unknown_gateway_returns_404(): void
    {
        $this->postJson('/api/v1/webhooks/payments/does-not-exist', [])
            ->assertNotFound();
    }

    public function test_invalid_signature_is_rejected_and_nothing_recorded(): void
    {
        $this->postJson('/api/v1/webhooks/payments/nonverifying', ['event_id' => 'evt-x'])
            ->assertStatus(401);

        $this->assertDatabaseCount('payment_webhook_events', 0);
    }

    public function test_charge_succeeded_webhook_confirms_pending_charge(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
            'amount' => '3.00',
        ]);

        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-charge-1',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
        ])->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
        ]);

        $this->assertDatabaseHas('payment_webhook_events', [
            'gateway' => 'fake',
            'event_id' => 'evt-charge-1',
            'status' => 'processed',
        ]);

        Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $e) => $e->paymentId === $payment->id
            && $e->orderId === $order->id
            && $e->amount->toString() === '3.00');
    }

    public function test_duplicate_event_id_is_acked_and_ignored(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
        ]);

        $payload = [
            'event_id' => 'evt-dup-1',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
        ];

        $this->postJson('/api/v1/webhooks/payments/fake', $payload)->assertOk();
        $this->postJson('/api/v1/webhooks/payments/fake', $payload)->assertOk();

        // Exactly one webhook row (UNIQUE(gateway, event_id)) and one dispatch.
        $this->assertSame(1, PaymentWebhookEvent::query()->where('event_id', 'evt-dup-1')->count());
        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);
    }

    public function test_charge_failed_webhook_marks_payment_failed(): void
    {
        Event::fake([PaymentFailed::class]);

        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
        ]);

        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-fail-1',
            'type' => 'charge.failed',
            'payment_id' => $payment->id,
            'failure_reason' => 'declined',
        ])->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Failed->value,
            'failure_reason' => 'declined',
        ]);

        Event::assertDispatched(PaymentFailed::class);
    }

    public function test_refund_succeeded_webhook_updates_parent_refunded_amount(): void
    {
        Event::fake([RefundIssued::class]);

        $order = OrderFactory::new()->create();
        $parent = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
        ]);
        $refund = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Refund,
            'parent_payment_id' => $parent->id,
            'amount' => '3.00',
            'status' => PaymentStatus::Pending,
        ]);

        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-refund-1',
            'type' => 'refund.succeeded',
            'payment_id' => $refund->id,
        ])->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $refund->id,
            'status' => PaymentStatus::Paid->value,
        ]);

        $this->assertSame('3.00', (string) $parent->fresh()->refunded_amount);
        Event::assertDispatched(RefundIssued::class);
    }

    public function test_already_processed_payment_is_not_re_applied(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
        ]);

        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-late-1',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
        ])->assertOk();

        // Row recorded + processed, but no duplicate dispatch for a paid payment.
        $this->assertDatabaseHas('payment_webhook_events', [
            'event_id' => 'evt-late-1',
            'status' => 'processed',
        ]);
        Event::assertNotDispatched(PaymentConfirmed::class);
    }

    public function test_gateway_binding_resolves_from_config(): void
    {
        $this->assertInstanceOf(FakeGateway::class, app(PaymentGateway::class));
        $this->assertSame('fake', app(PaymentGateway::class)->name());
    }
}
