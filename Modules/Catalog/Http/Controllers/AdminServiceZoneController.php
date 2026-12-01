<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Http\Requests\StoreServiceZoneRequest;
use Modules\Catalog\Http\Requests\UpdateDeliveryFeesRequest;
use Modules\Catalog\Http\Requests\UpdateServiceZoneRequest;
use Modules\Catalog\Http\Resources\ServiceZoneResource;
use Modules\Catalog\Models\ServiceZone;

class AdminServiceZoneController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ServiceZone::class);

        return ServiceZoneResource::collection(ServiceZone::query()->orderBy('city')->orderBy('district')->paginate(50));
    }

    public function store(StoreServiceZoneRequest $request): ServiceZoneResource
    {
        $zone = ServiceZone::query()->create($request->validated());
        Audit::record('service_zone.created', $zone, null, $zone->only(['city', 'district', 'pickup_fee', 'delivery_fee']));

        return new ServiceZoneResource($zone);
    }

    public function update(UpdateServiceZoneRequest $request, ServiceZone $zone): ServiceZoneResource
    {
        $old = $zone->only(array_keys($request->validated()));
        $zone->update($request->validated());
        Audit::record('service_zone.updated', $zone, $old, $zone->only(array_keys($request->validated())));

        return new ServiceZoneResource($zone->refresh());
    }

    public function updateFees(UpdateDeliveryFeesRequest $request, ServiceZone $zone): ServiceZoneResource
    {
        $old = $zone->only(array_keys($request->validated()));
        $zone->update($request->validated());
        Audit::record('delivery_fees.updated', $zone, $old, $zone->only(array_keys($request->validated())));

        return new ServiceZoneResource($zone->refresh());
    }

    public function destroy(ServiceZone $zone): ServiceZoneResource
    {
        $this->authorize('delete', $zone);
        $old = ['is_active' => $zone->is_active];
        $zone->update(['is_active' => false]);
        Audit::record('service_zone.deactivated', $zone, $old, ['is_active' => false]);

        return new ServiceZoneResource($zone->refresh());
    }
}
