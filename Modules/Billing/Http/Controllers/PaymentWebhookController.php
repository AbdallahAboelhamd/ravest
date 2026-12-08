<?php

namespace Modules\Billing\Http\Controllers;

use App\Contracts\PaymentGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Billing\Models\PaymentWebhookEvent;
use Modules\Billing\Services\PaymentWebhookProcessor;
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
    public function __construct(private PaymentWebhookProcessor $processor) {}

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

        // Integrity gate BEFORE recording: a rejected event must not burn
        // its idempotency key — the PSP (or a corrected retry) can deliver
        // the same event_id again and have it processed normally.
        if (! $this->processor->accepts($event)) {
            return response()->json(['message' => 'Rejected.'], 200);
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
        } catch (UniqueConstraintViolationException) {
            // Only a genuine duplicate (unique index hit) is acked silently —
            // transient DB errors must surface so the PSP retries.
            return response()->json(['message' => 'Duplicate event.'], 200);
        }

        try {
            $this->processor->applyEvent($event);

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
}
