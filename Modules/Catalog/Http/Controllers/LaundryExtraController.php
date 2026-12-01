<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Catalog\Http\Requests\ManageServicesScopeRequest;
use Modules\Catalog\Http\Requests\StoreLaundryExtraRequest;
use Modules\Catalog\Http\Requests\UpdateLaundryExtraRequest;
use Modules\Catalog\Http\Resources\LaundryExtraResource;
use Modules\Catalog\Models\LaundryExtra;

class LaundryExtraController extends Controller
{
    public function index(ManageServicesScopeRequest $request): AnonymousResourceCollection
    {
        return LaundryExtraResource::collection(LaundryExtra::query()->where('laundry_id', $request->integer('laundry_id'))->orderBy('id')->paginate(50));
    }

    public function store(StoreLaundryExtraRequest $request): LaundryExtraResource
    {
        $extra = LaundryExtra::query()->create($request->validated());
        Audit::record('laundry_extra.created', $extra, null, $extra->only(['laundry_id', 'name_ar', 'name_en', 'price', 'pricing_unit']));

        return new LaundryExtraResource($extra);
    }

    public function update(UpdateLaundryExtraRequest $request, LaundryExtra $extra): LaundryExtraResource
    {
        $data = $request->validated();
        $old = $extra->only(array_keys($data));
        $extra->update($data);
        Audit::record('laundry_extra.updated', $extra, $old, $extra->only(array_keys($data)));

        return new LaundryExtraResource($extra->refresh());
    }

    public function destroy(LaundryExtra $extra): Response
    {
        $this->authorize('manage', $extra);
        $extra->delete();
        Audit::record('laundry_extra.deleted', $extra, ['deleted_at' => null], ['deleted_at' => $extra->deleted_at?->toIso8601String()]);

        return response()->noContent();
    }
}
