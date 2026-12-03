<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Http\Requests\RejectDriverDocumentRequest;
use Modules\Admin\Http\Requests\UpdateDriverStatusRequest;
use Modules\Admin\Http\Resources\AdminDriverResource;
use Modules\Logistics\Enums\DriverStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DriverAdminController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return AdminDriverResource::collection(
            Driver::query()
                ->with(['user', 'documents' => fn ($query) => $query->where('is_current', 1)])
                ->orderByDesc('id')
                ->paginate(30)
        );
    }

    public function show(Driver $driver): AdminDriverResource
    {
        $driver->load(['user', 'documents' => fn ($query) => $query->where('is_current', 1)]);

        return new AdminDriverResource($driver);
    }

    public function updateStatus(UpdateDriverStatusRequest $request, Driver $driver): AdminDriverResource
    {
        $old = ['status' => $driver->status?->value];

        $driver->status = DriverStatus::from($request->validated('status'));
        $driver->save();

        // Suspending a driver also freezes the login account; re-approving
        // restores it (only when the user is currently suspended).
        if ($driver->status === DriverStatus::Suspended) {
            $driver->user?->update(['status' => 'suspended']);
        } elseif ($driver->status === DriverStatus::Approved && $driver->user?->status === 'suspended') {
            $driver->user->update(['status' => 'active']);
        }

        Audit::record('driver.status_changed', $driver, $old, ['status' => $driver->status->value]);

        $driver->load(['user', 'documents' => fn ($query) => $query->where('is_current', 1)]);

        return new AdminDriverResource($driver);
    }

    public function approveDocument(DriverDocument $document): JsonResponse
    {
        abort_unless($document->status === 'pending', 409, 'Only pending documents can be reviewed.');

        $document->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);

        Audit::record('driver_document.approved', $document,
            ['status' => 'pending'], ['status' => 'approved', 'type' => $document->type?->value]);

        return response()->json(['message' => 'Document approved.']);
    }

    public function rejectDocument(RejectDriverDocumentRequest $request, DriverDocument $document): JsonResponse
    {
        abort_unless($document->status === 'pending', 409, 'Only pending documents can be reviewed.');

        $document->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => $request->validated('reason'),
        ]);

        Audit::record('driver_document.rejected', $document,
            ['status' => 'pending'], ['status' => 'rejected', 'type' => $document->type?->value]);

        return response()->json(['message' => 'Document rejected.']);
    }

    public function documentFile(DriverDocument $document): BinaryFileResponse
    {
        abort_if($document->file_path === null
            || ! Storage::disk('local')->exists($document->file_path), 404);

        return response()->file(Storage::disk('local')->path($document->file_path));
    }
}
