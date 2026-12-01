<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Modules\Catalog\Http\Requests\LaundryProfileScopeRequest;
use Modules\Catalog\Http\Requests\UpdateLaundryProfileRequest;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Laundry;

class LaundryProfileController extends Controller
{
    public function show(LaundryProfileScopeRequest $request): LaundryResource
    {
        $laundry = Laundry::query()->findOrFail($request->integer('laundry_id'));

        return new LaundryResource($laundry);
    }

    public function update(UpdateLaundryProfileRequest $request): LaundryResource
    {
        $laundry = Laundry::query()->findOrFail($request->integer('laundry_id'));
        $data = $request->safe()->only([
            'name_ar', 'name_en', 'logo', 'phone', 'email', 'address_line', 'lat', 'lng', 'working_hours', 'is_open',
        ]);
        $old = $laundry->only(array_keys($data));
        $laundry->update($data);
        Audit::record('laundry.profile_updated', $laundry, $old, $laundry->only(array_keys($data)));

        return new LaundryResource($laundry->refresh());
    }
}
