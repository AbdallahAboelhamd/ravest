<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Route-loading regression coverage: module routes are auto-discovered
 * from each module's routes/api.php — a provider/discovery failure would
 * silently drop endpoints. Assert one representative route per module.
 */
class RouteRegistrationTest extends TestCase
{
    private function hasRoute(string $method, string $uri): bool
    {
        return collect(Route::getRoutes()->getRoutes())
            ->contains(fn ($route) => in_array($method, $route->methods(), true)
                && $route->uri() === $uri);
    }

    public function test_identity_auth_routes_registered(): void
    {
        $this->assertTrue($this->hasRoute('POST', 'api/v1/auth/otp/send'));
        $this->assertTrue($this->hasRoute('POST', 'api/v1/auth/register'));
        $this->assertTrue($this->hasRoute('POST', 'api/v1/auth/login'));
        $this->assertTrue($this->hasRoute('GET', 'api/v1/addresses'));
    }

    public function test_catalog_customer_routes_registered(): void
    {
        $this->assertTrue($this->hasRoute('GET', 'api/v1/customer/laundries'));
        $this->assertTrue($this->hasRoute('GET', 'api/v1/customer/categories'));
    }

    public function test_catalog_laundry_and_admin_routes_registered(): void
    {
        $this->assertTrue($this->hasRoute('GET', 'api/v1/laundry/profile'));
        $this->assertTrue($this->hasRoute('GET', 'api/v1/admin/zones'));
    }

    public function test_billing_webhook_route_registered(): void
    {
        $this->assertTrue($this->hasRoute('POST', 'api/v1/webhooks/payments/{gateway}'));
    }
}
