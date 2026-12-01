<?php

namespace Modules\Billing\Http\Controllers;

use App\Contracts\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use Throwable;

/**
 * POST /api/v1/webhooks/payments/{gateway}
 *
 * Flow (module-contracts.md §7): verify signature -> record event with
 * UNIQUE(gateway, event_id) idempotency -> act on the payment -> mark
 * processed. Duplicates and unparseable-but-verified payloads get a 200 so
 * the PSP does not retry forever; only signature failures are rejected.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        $class = config("payments.gateways.$gateway");

        if ($class === null || ! class_exists($class)) {
            return response()->json(['message' => 'Unknown gateway.'], 404);
        }

        /** @var PaymentGateway $handler */
        $handler = app($class);

        if (! $handler->verifyWebhook($request)) {
            logger()->warning('Payment webhook signature verification failed', ['gateway' => $gateway]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        try {
            $event = $handler->parseWebhook($request);
        } catch (Throwable $e) {
            logger()->warning('Payment webhook parse failed', ['gateway' => $gateway, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Unprocessable payload.'], 200);
        }

        // Idempotency gate: the UNIQUE(gateway, event_id) index decides. A
        // duplicate insert means the event was already received — ack and stop.
        try {
            $webhook = PaymentWebhookEvent::query()->create([
                'gateway' => $gateway,
                'event_id' => $event->eventId,
                'payload' => $request->all(),
                'received_at' => now(),
                'status' => 'pending',
            ]);
        } catch (Throwable) {
            return response()->json(['message' => 'Duplicate event.'], 200);
        }

        try {
            DB::transaction(function () use ($event): void {
                $this->apply($event->type, $event);
            });

            $webhook->update(['status' => 'processed', 'processed_at' => now()]);
        } catch (Throwable $e) {
            $webhook->update(['status' => 'failed', 'processed_at' => now()]);
            logger()->error('Payment webhook processing failed', [
                'gateway' => $gateway,
                'event_id' => $event->eventId,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(['message' => 'Received.'], 200);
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

    private function resolvePayment(object $event): ?Payment
    {
        if ($event->paymentId !== null) {
            return Payment::query()->lockForUpdate()->find($event->paymentId);
        }

        $ref = (string) ($event->payload['gateway_ref'] ?? '');

        return $ref === '' ? null : Payment::query()->lockForUpdate()->where('gateway_ref', $ref)->first();
    }
}
