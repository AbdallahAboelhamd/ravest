<?php

namespace Modules\Catalog\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Http\Requests\CatalogTermRequest;
use Modules\Catalog\Http\Resources\CategoryResource;
use Modules\Catalog\Http\Resources\GarmentTypeResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\GarmentType;

/**
 * Admin CRUD for the shared catalog dictionaries (categories, garment types)
 * — the lookup tables every laundry's services and prices hang off.
 */
class AdminCatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::query()->orderBy('sort_order')->orderBy('id')->paginate(50)
        );
    }

    public function garmentTypes(): AnonymousResourceCollection
    {
        return GarmentTypeResource::collection(
            GarmentType::query()->orderBy('sort_order')->orderBy('id')->paginate(50)
        );
    }

    public function storeCategory(CatalogTermRequest $request): CategoryResource
    {
        $category = Category::query()->create($request->validated());
        Audit::record('catalog.category_created', $category, null, $request->validated());

        return new CategoryResource($category);
    }

    public function updateCategory(CatalogTermRequest $request, Category $category): CategoryResource
    {
        $old = $category->only(['name_ar', 'name_en', 'icon', 'sort_order', 'is_active']);
        $category->update($request->validated());
        Audit::record('catalog.category_updated', $category, $old, $category->only(array_keys($request->validated())));

        return new CategoryResource($category->refresh());
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        abort_if($category->services()->exists(), 422, 'Category has services — deactivate it instead of deleting.');

        $old = $category->only(['name_ar', 'name_en', 'is_active']);
        $category->delete();
        Audit::record('catalog.category_deleted', $category, $old, null);

        return response()->json(null, 204);
    }

    public function storeGarmentType(CatalogTermRequest $request): GarmentTypeResource
    {
        $garmentType = GarmentType::query()->create($request->validated());
        Audit::record('catalog.garment_type_created', $garmentType, null, $request->validated());

        return new GarmentTypeResource($garmentType);
    }

    public function updateGarmentType(CatalogTermRequest $request, GarmentType $garmentType): GarmentTypeResource
    {
        $old = $garmentType->only(['name_ar', 'name_en', 'icon', 'sort_order', 'is_active']);
        $garmentType->update($request->validated());
        Audit::record('catalog.garment_type_updated', $garmentType, $old, $garmentType->only(array_keys($request->validated())));

        return new GarmentTypeResource($garmentType->refresh());
    }

    public function destroyGarmentType(GarmentType $garmentType): JsonResponse
    {
        abort_if($garmentType->servicePrices()->exists() || $garmentType->orderItems()->exists(),
            422, 'Garment type is referenced by prices or orders — deactivate it instead of deleting.');

        $old = $garmentType->only(['name_ar', 'name_en', 'is_active']);
        $garmentType->delete();
        Audit::record('catalog.garment_type_deleted', $garmentType, $old, null);

        return response()->json(null, 204);
    }
}
