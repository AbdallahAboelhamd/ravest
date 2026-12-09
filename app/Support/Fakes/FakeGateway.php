<?php

namespace App\Support\Fakes;

use App\Contracts\ChargeRequest;
use App\Contracts\GatewayCharge;
use App\Contracts\GatewayEvent;
use App\Contracts\GatewayRefund;
use App\Contracts\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Request;

class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createCharge(ChargeRequest $request): GatewayCharge
    {
        $this->assertFakeAllowed();

        return new GatewayCharge(
            gatewayRef: 'fake-'.$request->paymentId.'-'.bin2hex(random_bytes(4)),
            status: 'paid',
            checkoutUrl: null,
        );
    }

    public function refund(string $gatewayRef, Money $amount): GatewayRefund
    {
        $this->assertFakeAllowed();

        return new GatewayRefund(gatewayRef: 'fake-refund-'.$gatewayRef, status: 'refunded');
    }

    public function verifyWebhook(Request $request): bool
    {
        // The fake gateway must never accept webhooks outside local/testing —
        // a forged "payment confirmed" event would grant free orders. A public
        // staging box running APP_ENV=production is covered by this check.
        return app()->environment(['local', 'testing']);
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        // Replay bypasses verifyWebhook — a stored 'fake' event must never
        // mark a payment paid outside local/testing.
        $this->assertFakeAllowed();

        return new GatewayEvent(
            eventId: (string) ($request->input('event_id') ?? 'fake-'.bin2hex(random_bytes(4))),
            type: (string) $request->input('type', 'charge.succeeded'),
            paymentId: $request->input('payment_id') !== null ? (int) $request->input('payment_id') : null,
            amount: $request->input('amount') !== null ? Money::of((string) $request->input('amount')) : null,
            payload: $request->all(),
        );
    }

    /**
     * The fake gateway marks charges 'paid' without moving money — it must
     * never run outside local/testing, even if PAYMENT_GATEWAY is misconfigured.
     */
    private function assertFakeAllowed(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \LogicException('The fake payment gateway is disabled outside local/testing.');
        }
    }
}
