<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Http\Requests\ForceDriverOfflineRequest;
use Modules\Admin\Http\Requests\RejectDriverDocumentRequest;
use Modules\Admin\Http\Requests\UpdateDriverStatusRequest;
use Modules\Admin\Http\Resources\AdminDriverResource;
use Modules\Logistics\Enums\DriverAssignmentStatus;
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

    /** Live-map payload: every driver that has ever reported a position. */
    public function locations(): JsonResponse
    {
        $drivers = Driver::query()
            ->whereNotNull('last_lat')
            ->whereNotNull('last_lng')
            ->with(['user:id,name,phone', 'assignments' => fn ($query) => $query
                ->where('is_active', 1)
                ->whereIn('status', [
                    DriverAssignmentStatus::Assigned->value,
                    DriverAssignmentStatus::EnRoute->value,
                    DriverAssignmentStatus::Arrived->value,
                ])
                ->with('order:id,order_number')
                ->latest('id')
                ->limit(1)])
            ->orderByDesc('last_seen_at')
            ->get();

        return response()->json(['data' => $drivers->map(fn (Driver $driver): array => [
            'id' => $driver->id,
            'name' => $driver->user?->name,
            'phone' => $driver->user?->phone,
            'vehicle_type' => $driver->vehicle_type?->value,
            'plate_number' => $driver->plate_number,
            'status' => $driver->status?->value,
            'availability' => $driver->availability,
            'lat' => $driver->last_lat,
            'lng' => $driver->last_lng,
            'last_seen_at' => $driver->last_seen_at?->toIso8601String(),
            'stale' => $driver->last_seen_at === null || $driver->last_seen_at->lt(now()->subMinutes(10)),
            'active_assignment' => $driver->assignments->first() === null ? null : [
                'order_number' => $driver->assignments->first()->order?->order_number,
                'leg' => $driver->assignments->first()->leg?->value,
                'status' => $driver->assignments->first()->status?->value,
            ],
        ])->all()]);
    }

    /** Force a driver offline — stops new job offers; active jobs are untouched. */
    public function forceOffline(ForceDriverOfflineRequest $request, Driver $driver): AdminDriverResource
    {
        $old = ['availability' => $driver->availability];

        $driver->update(['availability' => 'offline']);

        Audit::record('driver.forced_offline', $driver, $old,
            ['availability' => 'offline', 'reason' => $request->validated('reason')]);

        $driver->load(['user', 'documents' => fn ($query) => $query->where('is_current', 1)]);

        return new AdminDriverResource($driver);
    }

    /** Performance aggregates for one driver over a trailing window. */
    public function performance(Request $request, Driver $driver): JsonResponse
    {
        $days = (int) $request->query('days', 30);
        abort_unless($days >= 1 && $days <= 365, 422, 'days must be between 1 and 365.');
        $since = now()->subDays($days);

        $offers = $driver->jobOffers()->where('sent_at', '>=', $since);
        $offersTotal = (clone $offers)->count();
        $offersAccepted = (clone $offers)->where('status', 'accepted')->count();

        $assignments = $driver->assignments()->where('assigned_at', '>=', $since);
        $completed = (clone $assignments)->where('status', DriverAssignmentStatus::Completed->value);
        $cancelled = (clone $assignments)->whereIn('status', [
            DriverAssignmentStatus::Cancelled->value,
            DriverAssignmentStatus::Rejected->value,
        ]);

        $onTime = (clone $completed)
            ->whereNotNull('order_id')
            ->whereHas('order', fn ($query) => $query->whereNotNull('estimated_ready_at'))
            ->get()
            ->filter(fn ($assignment) => $assignment->completed_at !== null
                && $assignment->completed_at->lte($assignment->order->estimated_ready_at))
            ->count();
        $withEstimate = (clone $completed)->whereHas('order', fn ($query) => $query->whereNotNull('estimated_ready_at'))->count();

        return response()->json(['data' => [
            'driver_id' => $driver->id,
            'window_days' => $days,
            'offers' => [
                'total' => $offersTotal,
                'accepted' => $offersAccepted,
                'rejected' => (clone $offers)->where('status', 'rejected')->count(),
                'expired' => (clone $offers)->where('status', 'expired')->count(),
                'acceptance_rate' => $offersTotal > 0 ? round($offersAccepted / $offersTotal * 100, 1) : null,
            ],
            'assignments' => [
                'total' => (clone $assignments)->count(),
                'completed' => (clone $completed)->count(),
                'cancelled' => (clone $cancelled)->count(),
            ],
            'on_time_delivery_rate' => $withEstimate > 0 ? round($onTime / $withEstimate * 100, 1) : null,
            'earnings' => [
                'total_trip_fees' => number_format((float) (clone $completed)->sum('trip_fee_snapshot'), 2, '.', ''),
                'total_distance_km' => number_format((float) (clone $completed)->sum('distance_km'), 2, '.', ''),
            ],
            'rating' => [
                'avg' => $driver->rating_avg,
                'count' => $driver->rating_count,
            ],
        ]]);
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
