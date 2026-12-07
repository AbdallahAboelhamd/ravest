<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\MarkPayoutFailedRequest;
use Modules\Admin\Http\Requests\MarkPayoutPaidRequest;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Http\Resources\PayoutResource;
use Modules\Billing\Models\Payout;
use Modules\Billing\Services\PayoutService;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayoutAdminController extends Controller
{
    public function __construct(private PayoutService $payouts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PayoutResource::collection(
            Payout::query()
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->orderByDesc('id')
                ->paginate(30)
        );
    }

    /** CSV export of payouts (e.g. for a batch bank transfer) with status filter. */
    public function export(Request $request): StreamedResponse
    {
        $payouts = Payout::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('id')
            ->cursor();

        return response()->streamDownload(function () use ($payouts): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'payee_type', 'payee_id', 'amount', 'currency', 'status', 'requested_at', 'processed_at', 'reference', 'failure_reason', 'batch_reference']);
            foreach ($payouts as $p) {
                fputcsv($out, [
                    $p->id, $p->payee_type, $p->payee_id, $p->amount, $p->currency, $p->status->value,
                    $p->requested_at?->toDateTimeString(), $p->processed_at?->toDateTimeString(),
                    $this->csvSafe($p->reference), $this->csvSafe($p->failure_reason), $this->csvSafe($p->batch_reference),
                ]);
            }
            fclose($out);
        }, 'payouts-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Neutralize spreadsheet formula injection (=, +, -, @, tab, CR). */
    private function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }

    /**
     * Mark a payout paid (bank/gateway trace required). Idempotency and
     * state transitions live in PayoutService; the controller only maps
     * the impossible transition to 409.
     */
    public function markPaid(MarkPayoutPaidRequest $request, Payout $payout): PayoutResource
    {
        abort_unless(in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing], true), 409,
            "Payout is {$payout->status->value} — cannot mark paid.");

        $paid = $this->payouts->markPaid(
            $payout->id,
            $request->validated('reference'),
            (int) $request->user()->id,
        );

        Audit::record('payout.marked_paid', $paid, ['status' => $payout->status->value],
            ['status' => 'paid', 'reference' => $paid->reference]);

        return new PayoutResource($paid);
    }

    /** Mark a payout failed — returns the held amount to the wallet. */
    public function markFailed(MarkPayoutFailedRequest $request, Payout $payout): PayoutResource
    {
        abort_unless(in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing], true), 409,
            "Payout is {$payout->status->value} — cannot mark failed.");

        try {
            $failed = $this->payouts->markFailed(
                $payout->id,
                $request->validated('reason'),
                (int) $request->user()->id,
            );
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('payout.marked_failed', $failed, ['status' => $payout->status->value],
            ['status' => 'failed', 'reason' => $failed->failure_reason]);

        return new PayoutResource($failed);
    }
}
