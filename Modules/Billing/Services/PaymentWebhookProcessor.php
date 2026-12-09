<?php

namespace Modules\Billing\Services;

use App\Contracts\GatewayEvent;
use App\Contracts\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use RuntimeException;

/**
 * Applies a parsed gateway event to the payments table. Shared by the public
 * webhook endpoint (fresh events) and the admin replay endpoint (stored
 * payloads) so both paths behave identically.
 */
class PaymentWebhookProcessor
{
    /**
     * Re-process a stored webhook event: rebuild a request from the recorded
     * payload, parse it through the gateway, apply, and mark processed.
     * Signature verification is skipped — the payload was already verified
     * when the event was first received.
     */
    public function replay(PaymentWebhookEvent $webhook): void
    {
        $class = config("payments.gateways.{$webhook->gateway}");

        if ($class === null || ! class_exists($class)) {
            throw new RuntimeException("Unknown gateway [{$webhook->gateway}].");
        }

        /** @var PaymentGateway $handler */
        $handler = app($class);

        // The payload must be sent as a JSON body — gateways parse via
        // $request->json(), which is empty for plain POST parameters, so
        // replay would silently no-op.
        $request = Request::create(
            '/webhooks/payments/'.$webhook->gateway,
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($webhook->payload ?? []),
        );
        $event = $handler->parseWebhook($request);

        DB::transaction(function () use ($event): void {
            $this->apply($event->type, $event);
        });

        $webhook->update(['status' => 'processed', 'processed_at' => now()]);
    }

    /** Apply a fresh parsed event inside the caller's flow. */
    public function applyEvent(GatewayEvent $event): void
    {
        DB::transaction(function () use ($event): void {
            $this->apply($event->type, $event);
        });
    }

    /**
     * Integrity pre-check run BEFORE the webhook event row is recorded.
     * Returns false when the event resolves to a pending payment whose
     * signed gateway reference or amount does not match — recording such
     * an event would burn its idempotency key and leave the payment
     * stuck Pending with no retry path.
     */
    public function accepts(GatewayEvent $event): bool
    {
        $payment = $this->resolvePayment($event);

        if ($payment === null || $payment->status !== PaymentStatus::Pending) {
            return true;
        }

        return $this->bindingMatches($payment, $event);
    }

    private function apply(string $type, object $event): void
    {
        $payment = $this->resolvePayment($event);

        if ($payment === null) {
            return;
        }

        // Idempotent at the payment level too: never re-apply a terminal state.
        if ($payment->status !== PaymentStatus::Pending) {
            return;
        }

        // Integrity binding: the signed gateway reference and amount must
        // match the resolved payment. Unsigned fields (e.g. Tap metadata.udf1)
        // can retarget a valid signature to a different payment — reject that.
        if (! $this->bindingMatches($payment, $event)) {
            return;
        }

        switch ($type) {
            case 'charge.succeeded':
                if ($payment->type !== PaymentType::Charge) {
                    return;
                }
                $payment->update(['status' => PaymentStatus::Paid->value, 'paid_at' => now()]);
                Event::dispatch(new PaymentConfirmed(
                    $payment->id,
                    (int) $payment->order_id,
                    $payment->type->value,
                    Money::of((string) $payment->amount),
                ));
                break;

            case 'charge.failed':
                if ($payment->type !== PaymentType::Charge) {
                    return;
                }
                $payment->update([
                    'status' => PaymentStatus::Failed->value,
                    'failure_reason' => (string) ($event->payload['failure_reason'] ?? 'Gateway reported failure'),
                ]);
                Event::dispatch(new PaymentFailed(
                    $payment->id,
                    (int) $payment->order_id,
                    $payment->type->value,
                    (string) ($event->payload['failure_reason'] ?? 'Gateway reported failure'),
                ));
                break;

            case 'refund.succeeded':
                if ($payment->type !== PaymentType::Refund) {
                    return;
                }
                $payment->update(['status' => PaymentStatus::Paid->value, 'refunded_at' => now()]);

                $parent = $payment->parent()->first();
                if ($parent !== null && $parent->status === PaymentStatus::Paid) {
                    $parent->update([
                        'refunded_amount' => Money::of((string) ($parent->refunded_amount ?? '0'))
                            ->add(Money::of((string) $payment->amount))
                            ->toString(),
                        'refunded_at' => now(),
                    ]);
                }

                Event::dispatch(new RefundIssued(
                    $payment->id,
                    (int) $payment->order_id,
                    Money::of((string) $payment->amount),
                ));
                break;
        }
    }

    /**
     * The signed gateway reference and amount must match the resolved
     * payment. Shared by accepts() (pre-record gate) and apply()
     * (defense in depth for replay/direct callers).
     */
    private function bindingMatches(Payment $payment, object $event): bool
    {
        $signedRef = (string) ($event->payload['id'] ?? $event->payload['gateway_ref'] ?? '');
        if ($signedRef !== '' && $payment->gateway_ref !== null && $payment->gateway_ref !== $signedRef) {
            logger()->warning('Payment webhook rejected: gateway_ref mismatch', [
                'payment_id' => $payment->id, 'event_ref' => $signedRef,
            ]);

            return false;
        }
        if ($event->amount !== null && ! $event->amount->equals(Money::of((string) $payment->amount))) {
            logger()->warning('Payment webhook rejected: amount mismatch', [
                'payment_id' => $payment->id,
                'event_amount' => (string) $event->amount,
                'payment_amount' => (string) $payment->amount,
            ]);

            return false;
        }

        return true;
    }

    private function resolvePayment(object $event): ?Payment
    {
        if ($event->paymentId !== null) {
            return Payment::query()->lockForUpdate()->find($event->paymentId);
        }

        $ref = (string) ($event->payload['gateway_ref'] ?? '');

        return $ref === '' ? null : Payment::query()->lockForUpdate()->where('gateway_ref', $ref)->first();
    }
}
