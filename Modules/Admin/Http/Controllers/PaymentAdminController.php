<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Resources\AdminPaymentResource;
use Modules\Admin\Http\Resources\AdminWebhookEventResource;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use Modules\Billing\Services\PaymentWebhookProcessor;
use RuntimeException;

class PaymentAdminController extends Controller
{
    public function __construct(private PaymentWebhookProcessor $webhooks) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $payments = Payment::query()
            ->with([
                'order:id,order_number,customer_id,laundry_id,status',
                'order.customer:id,name,email',
                'order.laundry:id,name_ar',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('gateway'), fn ($q) => $q->where('gateway', $request->string('gateway')->toString()))
            ->when($request->filled('order_id'), fn ($q) => $q->where('order_id', $request->integer('order_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('to')))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($inner) => $inner
                    ->where('gateway_ref', 'like', $term)
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', $term)));
            })
            ->orderByDesc('id')
            ->paginate(30);

        return AdminPaymentResource::collection($payments);
    }

    public function show(Payment $payment): AdminPaymentResource
    {
        $payment->load([
            'order:id,order_number,customer_id,laundry_id,status',
            'order.customer:id,name,email,phone',
            'order.laundry:id,name_ar,name_en',
            'parent:id,gateway_ref,amount,status',
        ]);

        return new AdminPaymentResource($payment);
    }

    /** Webhook event log — for spotting failed/unprocessed gateway callbacks. */
    public function webhookEvents(Request $request): AnonymousResourceCollection
    {
        $events = PaymentWebhookEvent::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('gateway'), fn ($q) => $q->where('gateway', $request->string('gateway')->toString()))
            ->orderByDesc('id')
            ->paginate(30);

        return AdminWebhookEventResource::collection($events);
    }

    /**
     * Re-process a stored webhook event (failed or stuck pending). The payload
     * was signature-verified on first receipt; replay skips verification.
     */
    public function replayWebhook(PaymentWebhookEvent $webhookEvent): JsonResponse
    {
        abort_if($webhookEvent->status === 'processed', 409, 'Webhook event already processed.');

        try {
            $this->webhooks->replay($webhookEvent);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        } catch (\Throwable $e) {
            $webhookEvent->update(['status' => 'failed', 'processed_at' => now()]);
            abort(422, 'Webhook replay failed: '.$e->getMessage());
        }

        Audit::record('payment_webhook.replayed', $webhookEvent, ['status' => 'failed'],
            ['status' => 'processed', 'event_id' => $webhookEvent->event_id]);

        return response()->json(['data' => ['id' => $webhookEvent->id, 'status' => 'processed']]);
    }
}
