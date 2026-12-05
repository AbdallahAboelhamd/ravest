<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\RejectApprovalRequest;
use Modules\Admin\Http\Requests\StoreApprovalRequest;
use Modules\Admin\Http\Resources\ApprovalRequestResource;
use Modules\Admin\Models\ApprovalRequest;
use Modules\Admin\Services\ApprovalService;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ApprovalRequestResource::collection(
            ApprovalRequest::query()
                ->with(['requester:id,name,email', 'reviewer:id,name,email'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
                ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
                ->latest('id')
                ->paginate(30)
        );
    }

    public function store(StoreApprovalRequest $request): ApprovalRequestResource
    {
        $approval = $this->approvals->requestWalletAdjustment(
            (int) $request->user()->id,
            (int) $request->validated('wallet_id'),
            $request->validated('direction'),
            (string) $request->validated('amount'),
            $request->validated('reason'),
        );

        Audit::record('approval.requested', $approval, null,
            ['type' => $approval->type, 'payload' => $approval->payload, 'reason' => $approval->reason]);

        return new ApprovalRequestResource($approval->load(['requester:id,name,email']));
    }

    public function approve(ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        abort_unless($approvalRequest->status === 'pending', 409, 'Request is not pending.');

        try {
            $approved = $this->approvals->approve($approvalRequest, (int) auth()->id());
        } catch (RuntimeException $e) {
            // Symfony HttpException extends RuntimeException — let real
            // HTTP errors (403 self-approval, 409 not pending) through.
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            abort(422, $e->getMessage());
        }

        Audit::record('approval.approved', $approved, ['status' => 'pending'],
            ['status' => 'approved', 'result_reference_id' => $approved->result_reference_id]);

        return new ApprovalRequestResource($approved->load(['requester:id,name,email', 'reviewer:id,name,email']));
    }

    public function reject(RejectApprovalRequest $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        try {
            $rejected = $this->approvals->reject($approvalRequest, (int) $request->user()->id, $request->validated('resolution_note'));
        } catch (RuntimeException $e) {
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            abort(422, $e->getMessage());
        }

        Audit::record('approval.rejected', $rejected, ['status' => 'pending'],
            ['status' => 'rejected', 'resolution_note' => $rejected->resolution_note]);

        return new ApprovalRequestResource($rejected->load(['requester:id,name,email', 'reviewer:id,name,email']));
    }
}
