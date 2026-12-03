<?php

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Http\Requests\BrowseLaundriesRequest;
use Modules\Catalog\Http\Resources\CategoryResource;
use Modules\Catalog\Http\Resources\GarmentTypeResource;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Laundry;

class CustomerCatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->where('is_active', true)->orderBy('sort_order')->paginate(50));
    }

    public function garmentTypes(): AnonymousResourceCollection
    {
        return GarmentTypeResource::collection(GarmentType::query()->where('is_active', true)->orderBy('sort_order')->paginate(50));
    }

    public function laundries(BrowseLaundriesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Laundry::query()
            ->select('laundries.*')
            ->where('status', 'approved')
            ->with([
                'services' => fn (Relation $services) => $services->where('is_active', true)->with(['prices' => fn (Relation $prices) => $prices->where('is_active', true)->with('garmentType')]),
                'extras' => fn (Relation $extras) => $extras->where('is_active', true),
                'offers' => fn (Relation $offers) => $offers->where('is_active', true)->where(function (Builder $active): void {
                    $active->whereNull('starts_at')->orWhere('starts_at', '<=', now('UTC'));
                })->where(function (Builder $active): void {
                    $active->whereNull('ends_at')->orWhere('ends_at', '>=', now('UTC'));
                }),
                'serviceZones' => fn (Relation $zones) => $zones->where('is_active', true),
                'favorites' => fn (Relation $favorites) => $favorites->where('user_id', $request->user()?->id ?? 0),
            ]);

        if (isset($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn (Builder $search) => $search->where('name_ar', 'like', $term)->orWhere('name_en', 'like', $term));
        }

        if (isset($filters['category_id'])) {
            $query->whereHas('services', fn (Builder $services) => $services->where('is_active', true)->where('category_id', $filters['category_id']));
        }

        if (isset($filters['open_now'])) {
            $query->where('is_open', (bool) $filters['open_now']);
        }

        if (isset($filters['lat'], $filters['lng'])) {
            $latitude = (string) $filters['lat'];
            $longitude = (string) $filters['lng'];
            $query->selectRaw('6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(lat - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(lat)) * POWER(SIN(RADIANS(lng - ?) / 2), 2))) AS distance_km', [$latitude, $latitude, $longitude]);

            if (isset($filters['radius_km'])) {
                $query->having('distance_km', '<=', (string) $filters['radius_km']);
            }

            $query->orderBy('distance_km');
        } else {
            $query->orderByDesc('rating_avg')->orderBy('id');
        }

        return LaundryResource::collection($query->paginate($filters['per_page'] ?? 15));
    }

    public function show(Laundry $laundry): LaundryResource
    {
        abort_unless($laundry->status === 'approved', 404);
        $laundry->load([
            'services' => fn (Relation $services) => $services->where('is_active', true)->with(['prices' => fn (Relation $prices) => $prices->where('is_active', true)->with('garmentType')]),
            'extras' => fn (Relation $extras) => $extras->where('is_active', true),
            'offers' => fn (Relation $offers) => $offers->where('is_active', true)
                ->where(function (Builder $active): void {
                    $active->whereNull('starts_at')->orWhere('starts_at', '<=', now('UTC'));
                })
                ->where(function (Builder $active): void {
                    $active->whereNull('ends_at')->orWhere('ends_at', '>=', now('UTC'));
                }),
            'serviceZones' => fn (Relation $zones) => $zones->where('is_active', true),
            'favorites' => fn (Relation $favorites) => $favorites->where('user_id', request()->user()?->id ?? 0),
        ]);

        return new LaundryResource($laundry);
    }
}
