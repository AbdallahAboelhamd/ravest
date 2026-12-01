<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Catalog\Http\Requests\ManageServicesScopeRequest;
use Modules\Catalog\Http\Requests\StoreOfferRequest;
use Modules\Catalog\Http\Requests\UpdateOfferRequest;
use Modules\Catalog\Http\Resources\OfferResource;
use Modules\Catalog\Models\Offer;

class LaundryOfferController extends Controller
{
    public function index(ManageServicesScopeRequest $request): AnonymousResourceCollection
    {
        return OfferResource::collection(Offer::query()->where('laundry_id', $request->integer('laundry_id'))->orderByDesc('id')->paginate(50));
    }

    public function store(StoreOfferRequest $request): OfferResource
    {
        $offer = Offer::query()->create($request->validated());
        Audit::record('offer.created', $offer, null, $offer->only(['laundry_id', 'name_ar', 'name_en', 'discount_type', 'value', 'code']));

        return new OfferResource($offer);
    }

    public function update(UpdateOfferRequest $request, Offer $offer): OfferResource
    {
        $data = $request->validated();
        $old = $offer->only(array_keys($data));
        $offer->update($data);
        Audit::record('offer.updated', $offer, $old, $offer->only(array_keys($data)));

        return new OfferResource($offer->refresh());
    }

    public function destroy(Offer $offer): Response
    {
        $this->authorize('manage', $offer);
        $offer->delete();
        Audit::record('offer.deleted', $offer, ['deleted_at' => null], ['deleted_at' => $offer->deleted_at?->toIso8601String()]);

        return response()->noContent();
    }
}
