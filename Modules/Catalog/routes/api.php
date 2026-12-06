<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\AdminCatalogController;
use Modules\Catalog\Http\Controllers\AdminLaundryController;
use Modules\Catalog\Http\Controllers\AdminServiceZoneController;
use Modules\Catalog\Http\Controllers\CustomerCatalogController;
use Modules\Catalog\Http\Controllers\FavoriteLaundryController;
use Modules\Catalog\Http\Controllers\LaundryDocumentController;
use Modules\Catalog\Http\Controllers\LaundryExtraController;
use Modules\Catalog\Http\Controllers\LaundryOfferController;
use Modules\Catalog\Http\Controllers\LaundryProfileController;
use Modules\Catalog\Http\Controllers\LaundryServiceController;
use Modules\Catalog\Http\Controllers\LaundryServicePriceController;
use Modules\Catalog\Http\Controllers\LaundryStaffController;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Catalog\Models\Offer;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;
use Modules\Catalog\Models\ServiceZone;
use Modules\Catalog\Policies\LaundryExtraPolicy;
use Modules\Catalog\Policies\LaundryPolicy;
use Modules\Catalog\Policies\LaundryStaffPolicy;
use Modules\Catalog\Policies\OfferPolicy;
use Modules\Catalog\Policies\ServicePolicy;
use Modules\Catalog\Policies\ServicePricePolicy;
use Modules\Catalog\Policies\ServiceZonePolicy;

Gate::policy(Laundry::class, LaundryPolicy::class);
Gate::policy(Service::class, ServicePolicy::class);
Gate::policy(ServicePrice::class, ServicePricePolicy::class);
Gate::policy(LaundryExtra::class, LaundryExtraPolicy::class);
Gate::policy(Offer::class, OfferPolicy::class);
Gate::policy(ServiceZone::class, ServiceZonePolicy::class);
Gate::policy(LaundryStaff::class, LaundryStaffPolicy::class);

Relation::morphMap([
    'laundry' => Laundry::class,
    'service' => Service::class,
    'service_price' => ServicePrice::class,
    'laundry_extra' => LaundryExtra::class,
    'offer' => Offer::class,
    'service_zone' => ServiceZone::class,
    'laundry_staff' => LaundryStaff::class,
]);

RateLimiter::for('catalog-public', function (Request $request): Limit {
    return Limit::perMinute(60)->by($request->ip() ?? 'unknown');
});

Route::middleware('throttle:catalog-public')->prefix('customer')->group(function (): void {
    Route::get('categories', [CustomerCatalogController::class, 'categories'])->name('customer.categories.index');
    Route::get('garment-types', [CustomerCatalogController::class, 'garmentTypes'])->name('customer.garment-types.index');
    Route::get('laundries', [CustomerCatalogController::class, 'laundries'])->name('customer.laundries.index');
    Route::get('laundries/{laundry}', [CustomerCatalogController::class, 'show'])->name('customer.laundries.show');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('customer/favorites', [FavoriteLaundryController::class, 'index'])->name('customer.favorites.index');
    Route::post('customer/favorites', [FavoriteLaundryController::class, 'store'])->name('customer.favorites.store');
    Route::delete('customer/favorites/{laundry}', [FavoriteLaundryController::class, 'destroy'])->name('customer.favorites.destroy');

    Route::post('laundry/onboard', [LaundryProfileController::class, 'onboard'])->name('laundry.onboard');
    Route::get('laundry/profile', [LaundryProfileController::class, 'show'])->name('laundry.profile.show');
    Route::patch('laundry/profile', [LaundryProfileController::class, 'update'])->name('laundry.profile.update');

    Route::apiResource('laundry/services', LaundryServiceController::class)
        ->parameters(['services' => 'service'])
        ->except(['create', 'edit']);

    Route::get('laundry/services/{service}/prices', [LaundryServicePriceController::class, 'index'])->name('laundry.services.prices.index');
    Route::post('laundry/services/{service}/prices', [LaundryServicePriceController::class, 'store'])->name('laundry.services.prices.store');
    Route::patch('laundry/services/{service}/prices/{servicePrice}', [LaundryServicePriceController::class, 'update'])->name('laundry.services.prices.update');
    Route::delete('laundry/services/{service}/prices/{servicePrice}', [LaundryServicePriceController::class, 'destroy'])->name('laundry.services.prices.destroy');

    Route::get('laundry/extras', [LaundryExtraController::class, 'index'])->name('laundry.extras.index');
    Route::post('laundry/extras', [LaundryExtraController::class, 'store'])->name('laundry.extras.store');
    Route::patch('laundry/extras/{extra}', [LaundryExtraController::class, 'update'])->name('laundry.extras.update');
    Route::delete('laundry/extras/{extra}', [LaundryExtraController::class, 'destroy'])->name('laundry.extras.destroy');

    Route::get('laundry/offers', [LaundryOfferController::class, 'index'])->name('laundry.offers.index');
    Route::post('laundry/offers', [LaundryOfferController::class, 'store'])->name('laundry.offers.store');
    Route::patch('laundry/offers/{offer}', [LaundryOfferController::class, 'update'])->name('laundry.offers.update');
    Route::delete('laundry/offers/{offer}', [LaundryOfferController::class, 'destroy'])->name('laundry.offers.destroy');

    Route::get('laundry/staff', [LaundryStaffController::class, 'index'])->name('laundry.staff.index');
    Route::post('laundry/staff', [LaundryStaffController::class, 'store'])->name('laundry.staff.store');
    Route::patch('laundry/staff/{staff}', [LaundryStaffController::class, 'update'])->name('laundry.staff.update');
    Route::delete('laundry/staff/{staff}', [LaundryStaffController::class, 'destroy'])->name('laundry.staff.destroy');

    Route::get('laundry/documents', [LaundryDocumentController::class, 'index'])->name('laundry.documents.index');
    Route::post('laundry/documents', [LaundryDocumentController::class, 'store'])->name('laundry.documents.store');
    Route::delete('laundry/documents/{document}', [LaundryDocumentController::class, 'destroy'])->name('laundry.documents.destroy');

    Route::middleware('can:laundries.view')->get('admin/laundries', [AdminLaundryController::class, 'index'])->name('admin.laundries.index');
    Route::patch('admin/laundries/{laundry}/approve', [AdminLaundryController::class, 'approve'])->name('admin.laundries.approve');
    Route::patch('admin/laundries/{laundry}/reject', [AdminLaundryController::class, 'reject'])->name('admin.laundries.reject');
    Route::patch('admin/laundries/{laundry}/suspend', [AdminLaundryController::class, 'suspend'])->name('admin.laundries.suspend');
    Route::patch('admin/laundries/{laundry}/reactivate', [AdminLaundryController::class, 'reactivate'])->name('admin.laundries.reactivate');
    Route::patch('admin/laundries/{laundry}/open', [AdminLaundryController::class, 'setOpen'])->name('admin.laundries.open');
    Route::get('admin/laundries/{laundry}/documents', [AdminLaundryController::class, 'documents'])->name('admin.laundries.documents');
    Route::get('admin/laundry-documents/{document}/file', [AdminLaundryController::class, 'documentFile'])->name('admin.laundry-documents.file');
    Route::post('admin/laundry-documents/{document}/approve', [AdminLaundryController::class, 'approveDocument'])->name('admin.laundry-documents.approve');
    Route::post('admin/laundry-documents/{document}/reject', [AdminLaundryController::class, 'rejectDocument'])->name('admin.laundry-documents.reject');

    // Shared catalog dictionaries — admin content management.
    Route::middleware('can:content.manage')->group(function (): void {
        Route::get('admin/catalog/categories', [AdminCatalogController::class, 'categories'])->name('admin.catalog.categories.index');
        Route::post('admin/catalog/categories', [AdminCatalogController::class, 'storeCategory'])->name('admin.catalog.categories.store');
        Route::patch('admin/catalog/categories/{category}', [AdminCatalogController::class, 'updateCategory'])->name('admin.catalog.categories.update');
        Route::delete('admin/catalog/categories/{category}', [AdminCatalogController::class, 'destroyCategory'])->name('admin.catalog.categories.destroy');
        Route::get('admin/catalog/garment-types', [AdminCatalogController::class, 'garmentTypes'])->name('admin.catalog.garment-types.index');
        Route::post('admin/catalog/garment-types', [AdminCatalogController::class, 'storeGarmentType'])->name('admin.catalog.garment-types.store');
        Route::patch('admin/catalog/garment-types/{garmentType}', [AdminCatalogController::class, 'updateGarmentType'])->name('admin.catalog.garment-types.update');
        Route::delete('admin/catalog/garment-types/{garmentType}', [AdminCatalogController::class, 'destroyGarmentType'])->name('admin.catalog.garment-types.destroy');
    });

    Route::apiResource('admin/zones', AdminServiceZoneController::class)
        ->parameters(['zones' => 'zone'])
        ->only(['index', 'store', 'update', 'destroy']);
    Route::patch('admin/zones/{zone}/delivery-fees', [AdminServiceZoneController::class, 'updateFees'])->name('admin.delivery-fees.update');
});
