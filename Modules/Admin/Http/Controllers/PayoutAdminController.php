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
