<?php

namespace Modules\Billing\Gateways;

use App\Contracts\ChargeRequest;
use App\Contracts\GatewayCharge;
use App\Contracts\GatewayEvent;
use App\Contracts\GatewayRefund;
use App\Contracts\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\Billing\Models\Payment;
use RuntimeException;

/**
 * Tap Payments (tap.company) — API v2.
 *
 * Charges are created on Tap's hosted page (source.id = src_all → mada,
 * cards, Apple Pay, STC Pay) and confirmed asynchronously via the post.url
 * webhook, verified with the documented hashstring HMAC-SHA256 scheme.
 */
class TapGateway implements PaymentGateway
{
    private const array FAILED_STATUSES = ['FAILED', 'DECLINED', 'VOID', 'REVERSED', 'CANCELLED', 'TIMEDOUT', 'ERROR'];

    public function name(): string
    {
        return 'tap';
    }

    public function createCharge(ChargeRequest $request): GatewayCharge
    {
        $payment = Payment::query()->with('user')->find($request->paymentId);
        $user = $payment?->user;

        $response = $this->client()->post('/charges/', array_filter([
            'amount' => (float) $request->amount->toString(),
            'currency' => Money::CURRENCY,
            'description' => $request->description,
            'metadata' => [
                'udf1' => (string) $request->paymentId,
                'udf2' => (string) ($request->metadata['order_id'] ?? ''),
            ],
            'reference' => array_filter([
                'transaction' => 'pay_'.$request->paymentId,
                'order' => isset($request->metadata['order_id']) ? 'order_'.$request->metadata['order_id'] : null,
            ]),
            'customer' => $user === null ? null : [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $this->phoneFor($user->phone),
            ],
            'source' => ['id' => 'src_all'],
            'save_card' => false,
            'post' => ['url' => $this->webhookUrl()],
            'redirect' => ['url' => $this->redirectUrl()],
        ], fn ($value) => $value !== null));

        $response->throw();
        $charge = $response->json();

        return new GatewayCharge(
            gatewayRef: (string) ($charge['id'] ?? ''),
            status: $this->mapChargeStatus((string) ($charge['status'] ?? '')),
            checkoutUrl: $charge['transaction']['url'] ?? null,
            failureReason: $charge['response']['message'] ?? $charge['gateway']['response']['message'] ?? null,
        );
    }

    public function refund(string $gatewayRef, Money $amount): GatewayRefund
    {
        $response = $this->client()->post('/refunds/', [
            'charge_id' => $gatewayRef,
            'amount' => (float) $amount->toString(),
            'currency' => Money::CURRENCY,
            'description' => 'RAVEST refund',
        ]);

        $response->throw();
        $refund = $response->json();
        $status = strtoupper((string) ($refund['status'] ?? ''));

        return new GatewayRefund(
            gatewayRef: (string) ($refund['id'] ?? ''),
            status: $status === 'REFUNDED' ? 'refunded' : strtolower($status),
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = $this->secretKey();
        $provided = (string) $request->header('hashstring', '');

        if ($secret === '' || $provided === '') {
            return false;
        }

        $body = $request->json()->all();

        // Signed fields must be scalar — arrays/objects would crash the
        // hashstring build (500 on a public endpoint) or worse.
        foreach (['id', 'amount', 'currency', 'status', 'created'] as $field) {
            if (array_key_exists($field, $body) && ! is_scalar($body[$field])) {
                return false;
            }
        }
        foreach (['reference', 'transaction', 'metadata'] as $field) {
            if (isset($body[$field]) && ! is_array($body[$field])) {
                return false;
            }
        }

        // Nested signed/parsed fields must be scalar too — an array here
        // would crash the hashstring build or the webhook parser (500).
        foreach (['gateway', 'payment'] as $field) {
            if (isset($body['reference'][$field]) && ! is_scalar($body['reference'][$field])) {
                return false;
            }
        }
        if (isset($body['transaction']['created']) && ! is_scalar($body['transaction']['created'])) {
            return false;
        }
        if (isset($body['created']) && ! is_scalar($body['created'])) {
            return false;
        }
        if (isset($body['metadata']['udf1']) && ! is_scalar($body['metadata']['udf1'])) {
            return false;
        }

        $amount = $body['amount'] ?? null;

        $toBeHashed = 'x_id'.($body['id'] ?? '')
            .'x_amount'.($amount === null ? '' : $this->formatAmount((float) $amount, (string) ($body['currency'] ?? '')))
            .'x_currency'.($body['currency'] ?? '')
            .'x_gateway_reference'.($body['reference']['gateway'] ?? '')
            .'x_payment_reference'.($body['reference']['payment'] ?? '')
            .'x_status'.($body['status'] ?? '')
            .'x_created'.($body['transaction']['created'] ?? $body['created'] ?? '');

        return hash_equals(hash_hmac('sha256', $toBeHashed, $secret), $provided);
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $body = $request->json()->all();
        $object = (string) ($body['object'] ?? 'charge');
        $status = strtoupper((string) ($body['status'] ?? ''));

        $type = match (true) {
            $object === 'refund' => $status === 'REFUNDED' ? 'refund.succeeded' : 'refund.pending',
            in_array($status, ['CAPTURED', 'AUTHORIZED'], true) => 'charge.succeeded',
            in_array($status, self::FAILED_STATUSES, true) => 'charge.failed',
            default => 'charge.pending',
        };

        $paymentId = isset($body['metadata']['udf1']) && ctype_digit((string) $body['metadata']['udf1'])
            ? (int) $body['metadata']['udf1']
            : null;

        return new GatewayEvent(
            eventId: (($body['id'] ?? 'tap-unknown').':'.$status),
            type: $type,
            paymentId: $paymentId,
            amount: isset($body['amount']) ? Money::of(number_format((float) $body['amount'], 2, '.', '')) : null,
            payload: $body + [
                'gateway_ref' => $body['id'] ?? null,
                'failure_reason' => $body['response']['message'] ?? $body['gateway']['response']['message'] ?? null,
            ],
        );
    }

    private function mapChargeStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'CAPTURED', 'AUTHORIZED' => 'paid',
            'INITIATED', 'IN_PROGRESS', 'PENDING' => 'pending',
            default => 'failed',
        };
    }

    /** SAR (and most Tap currencies here) use 2 decimals in the hashstring. */
    private function formatAmount(float $amount, string $currency): string
    {
        $decimals = in_array(strtoupper($currency), ['KWD', 'BHD', 'OMR', 'JOD'], true) ? 3 : 2;

        return number_format($amount, $decimals, '.', '');
    }

    private function phoneFor(?string $phone): ?array
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone) ?? '';
        $countryCode = (int) config('payments.tap.country_code', 966);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, (string) $countryCode)) {
            return ['country_code' => $countryCode, 'number' => substr($digits, strlen((string) $countryCode))];
        }

        return ['country_code' => $countryCode, 'number' => ltrim($digits, '0')];
    }

    private function client(): PendingRequest
    {
        $secret = $this->secretKey();

        if ($secret === '') {
            throw new RuntimeException('TAP_SECRET_KEY is not configured.');
        }

        return Http::baseUrl((string) config('payments.tap.api_url', 'https://api.tap.company/v2'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function secretKey(): string
    {
        return (string) config('payments.tap.secret_key', '');
    }

    private function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/webhooks/payments/tap';
    }

    private function redirectUrl(): string
    {
        return (string) (config('payments.tap.redirect_url') ?: config('app.url'));
    }
}
