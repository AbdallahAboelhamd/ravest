<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Resources\AdminPaymentResource;
use Modules\Admin\Http\Resources\AdminWebhookEventResource;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentWebhookEvent;
use Modules\Billing\Services\PaymentWebhookProcessor;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /**
     * Reconciliation report: internal payment state vs expectations —
     * stuck pending charges, paid rows missing paid_at/gateway_ref, and
     * webhook events that failed or never got processed.
     */
    public function reconciliation(): JsonResponse
    {
        $pendingExpiry = Settings::int('payment.pending_expiry_minutes', 15);

        $stuckPending = Payment::query()
            ->where('status', PaymentStatus::Pending->value)
            ->where('created_at', '<', now()->subMinutes($pendingExpiry))
            ->with('order:id,order_number')
            ->latest('id')->limit(100)->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id, 'order_number' => $p->order?->order_number,
                'amount' => $p->amount, 'gateway' => $p->gateway,
                'age_minutes' => (int) $p->created_at->diffInMinutes(now()),
            ]);

        $inconsistent = Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->where(fn ($q) => $q->whereNull('paid_at')->orWhereNull('gateway_ref'))
            ->with('order:id,order_number')
            ->latest('id')->limit(100)->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id, 'order_number' => $p->order?->order_number,
                'amount' => $p->amount, 'gateway' => $p->gateway,
                'missing' => collect(['paid_at', 'gateway_ref'])->filter(fn ($f) => $p->{$f} === null)->values()->all(),
            ]);

        $webhookSummary = PaymentWebhookEvent::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stuckWebhooks = PaymentWebhookEvent::query()
            ->where(fn ($q) => $q->where('status', 'failed')->orWhere(fn ($w) => $w->where('status', 'pending')->where('received_at', '<', now()->subHour())))
            ->latest('id')->limit(50)->get(['id', 'gateway', 'event_id', 'status', 'received_at']);

        return response()->json(['data' => [
            'stuck_pending_payments' => $stuckPending,
            'inconsistent_paid_payments' => $inconsistent,
            'webhook_events' => $webhookSummary,
            'stuck_webhook_events' => $stuckWebhooks,
        ]]);
    }

    /** CSV export of payments honoring the same filters as the index. */
    public function export(Request $request): StreamedResponse
    {
        $payments = Payment::query()
            ->with('order:id,order_number')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('gateway'), fn ($q) => $q->where('gateway', $request->string('gateway')->toString()))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('to')))
            ->orderBy('id')
            ->cursor();

        return response()->streamDownload(function () use ($payments): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'order_number', 'type', 'gateway', 'gateway_ref', 'amount', 'refunded_amount', 'currency', 'status', 'paid_at', 'created_at']);
            foreach ($payments as $p) {
                fputcsv($out, [
                    $p->id, $this->csvSafe($p->order?->order_number), $p->type->value, $p->gateway, $this->csvSafe($p->gateway_ref),
                    $p->amount, $p->refunded_amount, $p->currency, $p->status->value,
                    $p->paid_at?->toDateTimeString(), $p->created_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'payments-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Neutralize spreadsheet formula injection (=, +, -, @, tab, CR). */
    private function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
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
