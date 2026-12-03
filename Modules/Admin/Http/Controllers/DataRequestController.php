<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Http\Requests\AdminReasonRequest;
use Modules\Admin\Http\Requests\StoreDataRequest;
use Modules\Admin\Http\Resources\DataRequestResource;
use Modules\Admin\Models\DataRequest;
use Modules\Admin\Services\DataRequestService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** GDPR data requests: export user data as JSON, or anonymize the account. */
class DataRequestController extends Controller
{
    public function __construct(private DataRequestService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DataRequestResource::collection(
            DataRequest::query()
                ->with(['user:id,name,email,phone', 'requester:id,name', 'resolver:id,name'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
                ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
                ->latest('id')
                ->paginate(30)
        );
    }

    public function store(StoreDataRequest $request): JsonResponse
    {
        $dataRequest = DataRequest::query()->create([
            'user_id' => $request->validated('user_id'),
            'type' => $request->validated('type'),
            'status' => 'pending',
            'requested_by' => $request->user()->id,
            'note' => $request->validated('note'),
        ]);

        Audit::record('data_request.created', $dataRequest, null,
            ['type' => $dataRequest->type, 'target_user_id' => $dataRequest->user_id]);

        return response()->json(['data' => new DataRequestResource($dataRequest->load('user:id,name,email'))], 201);
    }

    /**
     * Fulfil a pending request. Export writes a JSON snapshot to storage;
     * delete anonymizes the user's PII while keeping financial records.
     */
    public function complete(AdminReasonRequest $request, DataRequest $dataRequest): DataRequestResource
    {
        abort_unless($dataRequest->status === 'pending', 409, 'Request is not pending.');

        if ($dataRequest->type === 'export') {
            $path = 'data-exports/user-'.$dataRequest->user_id.'-'.now()->format('YmdHis').'.json';
            Storage::disk('local')->put($path, json_encode(
                $this->service->exportUserData($dataRequest->user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            ));
            $dataRequest->export_path = $path;
        } else {
            $this->service->anonymize($dataRequest->user);
        }

        $dataRequest->update([
            'status' => 'completed',
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
            'resolution_note' => $request->validated('reason'),
        ]);

        Audit::record('data_request.completed', $dataRequest, ['status' => 'pending'],
            ['status' => 'completed', 'type' => $dataRequest->type, 'reason' => $request->validated('reason')]);

        return new DataRequestResource($dataRequest->fresh()->load(['user:id,name,email', 'requester:id,name', 'resolver:id,name']));
    }

    public function reject(AdminReasonRequest $request, DataRequest $dataRequest): DataRequestResource
    {
        abort_unless($dataRequest->status === 'pending', 409, 'Request is not pending.');

        $dataRequest->update([
            'status' => 'rejected',
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
            'resolution_note' => $request->validated('reason'),
        ]);

        Audit::record('data_request.rejected', $dataRequest, ['status' => 'pending'],
            ['status' => 'rejected', 'reason' => $request->validated('reason')]);

        return new DataRequestResource($dataRequest->fresh()->load(['user:id,name,email', 'requester:id,name', 'resolver:id,name']));
    }

    /** Download the generated export file (export-type requests only). */
    public function download(DataRequest $dataRequest): BinaryFileResponse
    {
        abort_unless($dataRequest->type === 'export' && $dataRequest->export_path !== null
            && Storage::disk('local')->exists($dataRequest->export_path), 404);

        return response()->file(Storage::disk('local')->path($dataRequest->export_path));
    }
}
