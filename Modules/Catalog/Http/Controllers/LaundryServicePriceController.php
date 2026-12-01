<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Http\Requests\StoreServicePriceRequest;
use Modules\Catalog\Http\Requests\UpdateServicePriceRequest;
use Modules\Catalog\Http\Resources\ServicePriceResource;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;

class LaundryServicePriceController extends Controller
{
    public function index(Service $service): AnonymousResourceCollection
    {
        $this->authorize('manageServices', $service->laundry);

        return ServicePriceResource::collection($service->prices()->with('garmentType')->paginate(50));
    }

    public function store(StoreServicePriceRequest $request, Service $service): ServicePriceResource
    {
        $data = [
            ...$request->safe()->only(['garment_type_id', 'price', 'is_active']),
            'laundry_id' => $service->laundry_id,
        ];
        $price = DB::transaction(function () use ($service, $data): ServicePrice {
            $lockedService = Service::query()->lockForUpdate()->findOrFail($service->getKey());
            $existing = ServicePrice::withTrashed()->where('service_id', $service->getKey());
            ($data['garment_type_id'] ?? null) === null
                ? $existing->whereNull('garment_type_id')
                : $existing->where('garment_type_id', $data['garment_type_id']);
            $price = $existing->first();

            if ($price && ! $price->trashed()) {
                throw ValidationException::withMessages([
                    'garment_type_id' => 'A price already exists for this service and garment type.',
                ]);
            }

            if ($price?->trashed()) {
                $price->restore();
                $price->update($data);
            } else {
                $price = $lockedService->prices()->create($data);
            }

            Audit::record('service_price.created', $price, null, $price->only(['laundry_id', 'service_id', 'garment_type_id', 'price']));

            return $price;
        });

        return new ServicePriceResource($price->load('garmentType'));
    }

    public function update(UpdateServicePriceRequest $request, Service $service, ServicePrice $servicePrice): ServicePriceResource
    {
        abort_unless((int) $servicePrice->service_id === (int) $service->getKey(), 404);
        $data = $request->validated();
        $old = $servicePrice->only(array_keys($data));
        $servicePrice->update($data);
        Audit::record('service_price.updated', $servicePrice, $old, $servicePrice->only(array_keys($data)));

        return new ServicePriceResource($servicePrice->refresh()->load('garmentType'));
    }

    public function destroy(Service $service, ServicePrice $servicePrice): Response
    {
        abort_unless((int) $servicePrice->service_id === (int) $service->getKey(), 404);
        $this->authorize('manage', $servicePrice);
        $servicePrice->delete();
        Audit::record('service_price.deleted', $servicePrice, ['deleted_at' => null], ['deleted_at' => $servicePrice->deleted_at?->toIso8601String()]);

        return response()->noContent();
    }
}
