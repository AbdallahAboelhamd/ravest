<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\RejectComplaintRequest;
use Modules\Admin\Http\Requests\ResolveComplaintRequest;
use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Engagement\Http\Resources\ComplaintResource;
use Modules\Engagement\Models\Complaint;
use Modules\Engagement\Services\ComplaintService;
use RuntimeException;

class ComplaintAdminController extends Controller
{
    public function __construct(private ComplaintService $complaints) {}

    /** Admin queue — filter by status (?status=pending). */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ComplaintResource::collection(
            Complaint::query()
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->orderBy('id')
                ->paginate(30)
        );
    }

    /**
     * Resolve from the queue: liability + optional refund. A non-zero
     * refund runs the full chain (refund payment → settlement reverse)
     * inside ComplaintService; the admin actor is recorded as resolver.
     */
    public function resolve(ResolveComplaintRequest $request, Complaint $complaint): ComplaintResource
    {
        abort_unless($complaint->status === ComplaintStatus::Pending || $complaint->status === ComplaintStatus::Investigating, 409,
            "Complaint is {$complaint->status->value} — cannot resolve.");

        $refundAmount = Money::of((string) ($request->validated('refund_amount') ?? '0'));

        // A complaint refund moves money — it needs the dedicated refund
        // permission, not just complaints.manage (separation of duties).
        abort_if(! $refundAmount->isZero() && ! $request->user()->can('orders.refund'), 403,
            'Refunding requires the orders.refund permission.');

        try {
            $resolved = $this->complaints->resolve(
                $complaint->id,
                $request->validated('resolution'),
                $request->validated('liability'),
                $refundAmount,
                (int) $request->user()->id,
            );
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('complaint.resolved', $resolved,
            ['status' => $complaint->status->value],
            ['status' => 'resolved', 'liability' => $resolved->liability, 'refund_payment_id' => $resolved->refund_payment_id]);

        return new ComplaintResource($resolved->fresh());
    }

    public function reject(RejectComplaintRequest $request, Complaint $complaint): ComplaintResource
    {
        abort_unless($complaint->status === ComplaintStatus::Pending || $complaint->status === ComplaintStatus::Investigating, 409,
            "Complaint is {$complaint->status->value} — cannot reject.");

        try {
            $rejected = $this->complaints->reject(
                $complaint->id,
                $request->validated('resolution'),
                (int) $request->user()->id,
            );
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('complaint.rejected', $rejected, ['status' => $complaint->status->value], ['status' => 'rejected']);

        return new ComplaintResource($rejected->fresh());
    }
}
