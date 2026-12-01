<?php

namespace Modules\Catalog\Providers;

use App\Contracts\OrderPricingService;
use App\Contracts\ZoneResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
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
use Modules\Catalog\Services\CatalogOrderPricingService;
use Modules\Catalog\Services\ServiceZoneResolver;

class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderPricingService::class, CatalogOrderPricingService::class);
        $this->app->bind(ZoneResolver::class, ServiceZoneResolver::class);
    }

    public function boot(): void
    {
        Gate::policy(Laundry::class, LaundryPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(ServicePrice::class, ServicePricePolicy::class);
        Gate::policy(LaundryExtra::class, LaundryExtraPolicy::class);
        Gate::policy(Offer::class, OfferPolicy::class);
        Gate::policy(ServiceZone::class, ServiceZonePolicy::class);
        Gate::policy(LaundryStaff::class, LaundryStaffPolicy::class);

        RateLimiter::for('catalog-public', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->ip() ?? 'unknown');
        });
    }
}
