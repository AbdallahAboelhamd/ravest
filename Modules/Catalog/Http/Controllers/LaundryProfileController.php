<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Support\Str;
use Modules\Catalog\Http\Requests\LaundryOnboardRequest;
use Modules\Catalog\Http\Requests\LaundryProfileScopeRequest;
use Modules\Catalog\Http\Requests\UpdateLaundryProfileRequest;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Laundry;

class LaundryProfileController extends Controller
{
    public function onboard(LaundryOnboardRequest $request): LaundryResource
    {
        $user = $request->user();
        abort_if(Laundry::query()->where('owner_id', $user->id)->exists(), 409, 'Laundry profile already exists.');

        $data = $request->safe()->only([
            'name_ar', 'name_en', 'phone', 'email', 'address_line', 'lat', 'lng', 'working_hours',
        ]);
        $data['slug'] = $this->uniqueSlug($data['name_en']);

        $laundry = Laundry::query()->create($data + [
            'owner_id' => $user->id,
            'status' => 'pending',
            'is_open' => false,
        ]);
        Audit::record('laundry.onboarded', $laundry, null, ['owner_id' => $user->id, 'name_en' => $laundry->name_en]);

        return new LaundryResource($laundry);
    }

    private function uniqueSlug(string $nameEn): string
    {
        $base = Str::slug($nameEn) ?: 'laundry';
        $slug = $base;
        $i = 1;
        while (Laundry::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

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
