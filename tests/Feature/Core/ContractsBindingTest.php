<?php

namespace Tests\Feature\Core;

use App\Contracts\CommissionResolver;
use App\Contracts\DriverEarningsCalculator;
use App\Contracts\LoyaltyPointsService;
use App\Contracts\OrderPricingService;
use App\Contracts\OrderStateMachine;
use App\Contracts\PaymentGateway;
use App\Contracts\PaymentService;
use App\Contracts\SettlementService;
use App\Contracts\ZoneResolver;
use Modules\Billing\Providers\BillingServiceProvider;
use Modules\Catalog\Providers\CatalogServiceProvider;
use Modules\Identity\Providers\IdentityServiceProvider;
use Tests\TestCase;

/**
 * Regression coverage for the Phase-0 module auto-discovery bug
 * (class_basename never stripped the suffix, so module providers
 * silently never registered) and for §5 contract bindings resolving.
 */
class ContractsBindingTest extends TestCase
{
    public function test_module_service_providers_are_registered(): void
    {
        $this->assertNotNull(app()->getProvider(IdentityServiceProvider::class));
        $this->assertNotNull(app()->getProvider(CatalogServiceProvider::class));
        $this->assertNotNull(app()->getProvider(BillingServiceProvider::class));
    }

    public function test_every_contract_resolves_from_the_container(): void
    {
        $contracts = [
            OrderStateMachine::class,
            OrderPricingService::class,
            PaymentService::class,
            PaymentGateway::class,
            DriverEarningsCalculator::class,
            LoyaltyPointsService::class,
            CommissionResolver::class,
            SettlementService::class,
            ZoneResolver::class,
        ];

        foreach ($contracts as $contract) {
            $this->assertInstanceOf($contract, app($contract), "{$contract} did not resolve");
        }
    }

    public function test_billing_module_bindings_win_over_phase0_fakes(): void
    {
        $this->assertInstanceOf(
            \Modules\Billing\Services\PaymentService::class,
            app(PaymentService::class),
        );
        $this->assertInstanceOf(
            \Modules\Billing\Services\SettlementService::class,
            app(SettlementService::class),
        );
    }
}
