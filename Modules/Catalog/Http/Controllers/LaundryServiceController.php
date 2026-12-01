<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Catalog\Http\Requests\ManageServicesScopeRequest;
use Modules\Catalog\Http\Requests\StoreServiceRequest;
use Modules\Catalog\Http\Requests\UpdateServiceRequest;
use Modules\Catalog\Http\Resources\ServiceResource;
use Modules\Catalog\Models\Service;

class LaundryServiceController extends Controller
{
    public function index(ManageServicesScopeRequest $request): AnonymousResourceCollection
    {
        $services = Service::query()->where('laundry_id', $request->integer('laundry_id'))->with('prices.garmentType')->orderBy('sort_order')->paginate(50);

        return ServiceResource::collection($services);
    }

    public function store(StoreServiceRequest $request): ServiceResource
    {
        $service = Service::query()->create($request->validated());
        Audit::record('service.created', $service, null, $service->only(['laundry_id', 'category_id', 'name_ar', 'name_en', 'unit', 'min_order_amount']));

        return new ServiceResource($service->load('prices.garmentType'));
    }

    public function show(Service $service): ServiceResource
    {
        $this->authorize('manage', $service);

        return new ServiceResource($service->load('prices.garmentType'));
    }

    public function update(UpdateServiceRequest $request, Service $service): ServiceResource
    {
        $data = $request->validated();
        $old = $service->only(array_keys($data));
        $service->update($data);
        Audit::record('service.updated', $service, $old, $service->only(array_keys($data)));

        return new ServiceResource($service->refresh()->load('prices.garmentType'));
    }

    public function destroy(Service $service): Response
    {
        $this->authorize('manage', $service);
        $service->delete();
        Audit::record('service.deleted', $service, ['deleted_at' => null], ['deleted_at' => $service->deleted_at?->toIso8601String()]);

        return response()->noContent();
    }
}
