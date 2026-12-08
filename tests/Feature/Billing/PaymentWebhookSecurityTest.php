<?php

namespace Tests\Feature\Billing;

use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\Payment;
use Modules\Orders\Database\Factories\OrderFactory;

/**
 * Regression tests for the red-team findings against the payment webhook:
 * integrity binding (M1), event-id burn on rejection (F1) and nested
 * non-scalar fields crashing signature verification (F2/L1).
 */
class PaymentWebhookSecurityTest extends BillingTestCase
{
    private function pendingCharge(string $amount = '3.00'): Payment
    {
        return Payment::factory()->create([
            'order_id' => OrderFactory::new()->create()->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
            'amount' => $amount,
        ]);
    }

    public function test_rejected_event_does_not_burn_event_id(): void
    {
        $payment = $this->pendingCharge();

        // Amount mismatch: the event is rejected BEFORE being recorded,
        // so its idempotency key stays free for a corrected retry.
        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-sec-1',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
            'amount' => '0.01',
        ])->assertOk()->assertJsonPath('message', 'Rejected.');

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertDatabaseCount('payment_webhook_events', 0);

        // The same event_id with matching data must process normally.
        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-sec-1',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
            'amount' => '3.00',
        ])->assertOk()->assertJsonPath('message', 'Received.');

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', [
            'gateway' => 'fake',
            'event_id' => 'evt-sec-1',
            'status' => 'processed',
        ]);
    }

    public function test_matching_event_is_still_processed(): void
    {
        $payment = $this->pendingCharge();

        $this->postJson('/api/v1/webhooks/payments/fake', [
            'event_id' => 'evt-sec-2',
            'type' => 'charge.succeeded',
            'payment_id' => $payment->id,
            'amount' => '3.00',
        ])->assertOk()->assertJsonPath('message', 'Received.');

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_tap_webhook_nested_array_fields_return_401_not_500(): void
    {
        config()->set('payments.tap.secret_key', 'test-secret');

        $bodies = [
            'reference.gateway' => ['reference' => ['gateway' => ['x']]],
            'reference.payment' => ['reference' => ['payment' => ['x']]],
            'transaction.created' => ['transaction' => ['created' => ['x']]],
            'created' => ['created' => ['x']],
            'metadata.udf1' => ['metadata' => ['udf1' => ['x']]],
        ];

        foreach ($bodies as $case => $extra) {
            $response = $this->postJson('/api/v1/webhooks/payments/tap', array_merge([
                'id' => 'chg_1',
                'amount' => '3.00',
                'currency' => 'SAR',
                'status' => 'CAPTURED',
            ], $extra), ['hashstring' => 'invalid-signature']);

            $this->assertSame(401, $response->status(), "Case {$case} should be rejected, not crash.");
        }
    }
}
