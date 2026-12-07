<?php

namespace Modules\Catalog\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Events\LaundryApproved;
use Modules\Catalog\Events\LaundryRejected;
use Modules\Catalog\Http\Requests\DecideLaundryRequest;
use Modules\Catalog\Http\Requests\ReactivateLaundryRequest;
use Modules\Catalog\Http\Requests\SetLaundryOpenRequest;
use Modules\Catalog\Http\Requests\SuspendLaundryRequest;
use Modules\Catalog\Http\Resources\LaundryDocumentResource;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryDocument;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminLaundryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Laundry::class);

        return LaundryResource::collection(Laundry::query()->orderBy('id')->paginate(50));
    }

    public function approve(DecideLaundryRequest $request, Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'pending', 409, 'Only pending laundries can be approved.');
        $old = ['status' => $laundry->status];
        $laundry->update(['status' => 'approved']);
        Audit::record('laundry.approved', $laundry, $old, ['status' => 'approved']);
        LaundryApproved::dispatch((int) $laundry->getKey(), (int) $laundry->owner_id);

        return new LaundryResource($laundry->refresh());
    }

    public function reject(DecideLaundryRequest $request, Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'pending', 409, 'Only pending laundries can be rejected.');
        abort_if(blank($request->validated('reason')), 422, 'A rejection reason is required.');
        $old = ['status' => $laundry->status];
        $laundry->update(['status' => 'rejected']);
        Audit::record('laundry.rejected', $laundry, $old, ['status' => 'rejected', 'reason' => $request->validated('reason')]);
        LaundryRejected::dispatch((int) $laundry->getKey(), (int) $laundry->owner_id, $request->validated('reason'));

        return new LaundryResource($laundry->refresh());
    }

    /** Freeze: hide from customers + suspend owner and staff user accounts. */
    public function suspend(SuspendLaundryRequest $request, Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'approved', 409, 'Only approved laundries can be suspended.');
        $old = ['status' => $laundry->status];
        $laundry->update(['status' => 'suspended', 'is_open' => false]);
        $this->setUserStatus($laundry, 'suspended');
        Audit::record('laundry.suspended', $laundry, $old,
            ['status' => 'suspended', 'reason' => $request->validated('reason')]);

        return new LaundryResource($laundry->refresh());
    }

    /** Reactivate: back to approved + restore owner/staff accounts. */
    public function reactivate(ReactivateLaundryRequest $request, Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'suspended', 409, 'Only suspended laundries can be reactivated.');
        $old = ['status' => $laundry->status];
        $laundry->update(['status' => 'approved']);
        $this->setUserStatus($laundry, 'active');
        Audit::record('laundry.reactivated', $laundry, $old, ['status' => 'approved']);

        return new LaundryResource($laundry->refresh());
    }

    /**
     * Force open/close: flips is_open only — status and staff accounts are
     * untouched, so in-flight orders keep flowing while new ones are blocked.
     */
    public function setOpen(SetLaundryOpenRequest $request, Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'approved', 409, 'Only approved laundries can be opened or closed.');
        $old = ['is_open' => $laundry->is_open];
        $laundry->update(['is_open' => $request->boolean('is_open')]);
        Audit::record('laundry.open_changed', $laundry, $old,
            ['is_open' => $laundry->is_open, 'reason' => $request->validated('reason')]);

        return new LaundryResource($laundry->refresh());
    }

    public function documents(Laundry $laundry): AnonymousResourceCollection
    {
        $this->authorize('view', $laundry);

        return LaundryDocumentResource::collection(
            $laundry->documents()->latest('id')->paginate(30),
        );
    }

    public function approveDocument(LaundryDocument $document): JsonResponse
    {
        $this->authorize('approve', Laundry::class);
        abort_unless($document->status === 'pending', 409, 'Only pending documents can be reviewed.');

        $document->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);
        Audit::record('laundry_document.approved', $document,
            ['status' => 'pending'], ['status' => 'approved']);

        return response()->json(['message' => 'Document approved.']);
    }

    public function rejectDocument(DecideLaundryRequest $request, LaundryDocument $document): JsonResponse
    {
        $this->authorize('approve', Laundry::class);
        abort_unless($document->status === 'pending', 409, 'Only pending documents can be reviewed.');
        abort_if(blank($request->validated('reason')), 422, 'A rejection reason is required.');

        $document->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => $request->validated('reason'),
        ]);
        Audit::record('laundry_document.rejected', $document,
            ['status' => 'pending'], ['status' => 'rejected', 'reason' => $request->validated('reason')]);

        return response()->json(['message' => 'Document rejected.']);
    }

    public function documentFile(LaundryDocument $document): BinaryFileResponse
    {
        $this->authorize('viewAny', Laundry::class);
        abort_if($document->file_path === null
            || ! Storage::disk('local')->exists($document->file_path), 404);

        return response()->file(Storage::disk('local')->path($document->file_path));
    }

    private function setUserStatus(Laundry $laundry, string $status): void
    {
        $userIds = $laundry->staff()->pluck('user_id')->push($laundry->owner_id)->unique();

        if ($status === 'suspended') {
            // Only freeze currently-active accounts and tag them, so a later
            // fraud/abuse suspension is never silently undone by reactivation.
            User::query()->whereIn('id', $userIds)->where('status', 'active')
                ->update(['status' => 'suspended', 'suspended_laundry_id' => $laundry->id]);
        } else {
            User::query()->whereIn('id', $userIds)->where('suspended_laundry_id', $laundry->id)
                ->update(['status' => 'active', 'suspended_laundry_id' => null]);
        }
    }
}
