<?php

namespace Tests\Feature\Billing;

use App\Contracts\PaymentGateway;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Gateways\TapGateway;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\PaymentService;
use Modules\Orders\Database\Factories\OrderFactory;

class TapGatewayTest extends BillingTestCase
{
    private const SECRET = 'sk_test_unit_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.tap.secret_key', self::SECRET);
        config()->set('payments.tap.api_url', 'https://api.tap.company/v2');
    }

    public function test_initiate_charge_creates_a_pending_tap_charge_with_checkout_url(): void
    {
        Event::fake([PaymentConfirmed::class]);
        config()->set('payments.gateway', 'tap');

        Http::fake([
            'api.tap.company/*' => Http::response([
                'id' => 'chg_test_1',
                'status' => 'INITIATED',
                'transaction' => ['url' => 'https://checkout.tap.company/pay/chg_test_1'],
            ], 201),
        ]);

        $order = OrderFactory::new()->create(['platform_fee' => '3.00']);
        $intent = app(PaymentService::class)->initiateCharge($order->id);

        $payment = Payment::findOrFail($intent->paymentId);

        // Async gateway: stays Pending until the webhook confirms — never Failed.
        $this->assertSame(PaymentStatus::Pending->value, $payment->status->value);
        $this->assertSame('chg_test_1', $payment->gateway_ref);
        $this->assertSame('https://checkout.tap.company/pay/chg_test_1', $payment->metadata['checkout_url']);
        $this->assertSame('https://checkout.tap.company/pay/chg_test_1', $intent->checkoutUrl);
        Event::assertNotDispatched(PaymentConfirmed::class);

        Http::assertSent(function ($request): bool {
            return str_ends_with($request->url(), '/charges/')
                && (float) $request['amount'] === 3.0
                && $request['currency'] === 'SAR'
                && $request['source']['id'] === 'src_all'
                && str_ends_with($request['post']['url'], '/api/v1/webhooks/payments/tap')
                && ctype_digit((string) $request['metadata']['udf1']);
        });
    }

    public function test_captured_charge_webhook_confirms_the_payment(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
            'gateway' => 'tap',
            'gateway_ref' => 'chg_test_2',
            'amount' => '3.00',
        ]);

        $body = $this->tapChargeBody($payment->id, 'CAPTURED');

        $this->withHeader('hashstring', $this->tapHash($body))
            ->postJson('/api/v1/webhooks/payments/tap', $body)
            ->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
        ]);
        $this->assertNotNull($payment->fresh()->paid_at);

        $this->assertDatabaseHas('payment_webhook_events', [
            'gateway' => 'tap',
            'event_id' => 'chg_test_2:CAPTURED',
            'status' => 'processed',
        ]);

        Event::assertDispatched(PaymentConfirmed::class);
    }

    public function test_failed_charge_webhook_marks_the_payment_failed(): void
    {
        $order = OrderFactory::new()->create();
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'status' => PaymentStatus::Pending,
            'gateway' => 'tap',
            'gateway_ref' => 'chg_test_3',
        ]);

        $body = $this->tapChargeBody($payment->id, 'FAILED');
        $body['response'] = ['code' => '005', 'message' => 'Do not honor'];

        $this->withHeader('hashstring', $this->tapHash($body))
            ->postJson('/api/v1/webhooks/payments/tap', $body)
            ->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Failed->value,
            'failure_reason' => 'Do not honor',
        ]);
    }

    public function test_webhook_with_a_bad_signature_is_rejected(): void
    {
        $body = $this->tapChargeBody(1, 'CAPTURED');

        $this->withHeader('hashstring', str_repeat('0', 64))
            ->postJson('/api/v1/webhooks/payments/tap', $body)
            ->assertUnauthorized();

        $this->assertDatabaseCount('payment_webhook_events', 0);
    }

    public function test_webhook_without_hashstring_header_is_rejected(): void
    {
        $this->postJson('/api/v1/webhooks/payments/tap', $this->tapChargeBody(1, 'CAPTURED'))
            ->assertUnauthorized();
    }

    public function test_gateway_resolves_via_config_and_names_itself_tap(): void
    {
        config()->set('payments.gateway', 'tap');

        $this->assertInstanceOf(TapGateway::class, app(PaymentGateway::class));
        $this->assertSame('tap', app(TapGateway::class)->name());
    }

    public function test_refund_calls_the_tap_refunds_endpoint(): void
    {
        Http::fake([
            'api.tap.company/*' => Http::response(['id' => 'ref_1', 'status' => 'REFUNDED'], 201),
        ]);

        $refund = app(TapGateway::class)->refund('chg_test_1', Money::of('3.00'));

        $this->assertSame('ref_1', $refund->gatewayRef);
        $this->assertSame('refunded', $refund->status);

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/refunds/')
            && $request['charge_id'] === 'chg_test_1'
            && (float) $request['amount'] === 3.0
            && $request['currency'] === 'SAR');
    }

    /** @return array<string, mixed> */
    private function tapChargeBody(int $paymentId, string $status): array
    {
        return [
            'id' => 'chg_test_'.($status === 'CAPTURED' ? '2' : ($status === 'FAILED' ? '3' : '1')),
            'object' => 'charge',
            'status' => $status,
            'amount' => 3.0,
            'currency' => 'SAR',
            'transaction' => ['created' => '1698392202943'],
            'reference' => [
                'gateway' => 'mada_pg123',
                'payment' => '4327230736106619650',
                'transaction' => 'pay_'.$paymentId,
                'order' => 'ord_'.$paymentId,
            ],
            'metadata' => ['udf1' => (string) $paymentId],
            'response' => ['code' => '000', 'message' => 'Captured'],
        ];
    }

    /** Replicates Tap's documented hashstring: HMAC-SHA256 over x_-prefixed fields. */
    private function tapHash(array $body): string
    {
        $amount = $body['amount'] ?? null;

        $toBeHashed = 'x_id'.($body['id'] ?? '')
            .'x_amount'.($amount === null ? '' : number_format((float) $amount, 2, '.', ''))
            .'x_currency'.($body['currency'] ?? '')
            .'x_gateway_reference'.($body['reference']['gateway'] ?? '')
            .'x_payment_reference'.($body['reference']['payment'] ?? '')
            .'x_status'.($body['status'] ?? '')
            .'x_created'.($body['transaction']['created'] ?? $body['created'] ?? '');

        return hash_hmac('sha256', $toBeHashed, self::SECRET);
    }
}
