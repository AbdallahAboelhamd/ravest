<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Events\LaundryApproved;
use Modules\Catalog\Events\LaundryRejected;
use Modules\Catalog\Http\Requests\DecideLaundryRequest;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Laundry;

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
}
