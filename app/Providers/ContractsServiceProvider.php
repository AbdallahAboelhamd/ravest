<?php

namespace App\Providers;

use App\Contracts\CommissionResolver;
use App\Contracts\DriverEarningsCalculator;
use App\Contracts\LoyaltyPointsService;
use App\Contracts\OrderPricingService;
use App\Contracts\OrderStateMachine;
use App\Contracts\PaymentGateway;
use App\Contracts\PaymentService;
use App\Contracts\SettlementService;
use App\Contracts\ZoneResolver;
use App\Support\Fakes\FakeCommissionResolver;
use App\Support\Fakes\FakeDriverEarningsCalculator;
use App\Support\Fakes\FakeGateway;
use App\Support\Fakes\FakeLoyaltyPointsService;
use App\Support\Fakes\FakeOrderPricingService;
use App\Support\Fakes\FakeOrderStateMachine;
use App\Support\Fakes\FakePaymentService;
use App\Support\Fakes\FakeSettlementService;
use App\Support\Fakes\FakeZoneResolver;
use Illuminate\Support\ServiceProvider;

class ContractsServiceProvider extends ServiceProvider
{
    /**
     * Phase-0 bindings: interfaces → Fake implementations.
     * Each owning module re-binds its interface in its own ServiceProvider.
     */
    public function register(): void
    {
        $this->app->bind(OrderStateMachine::class, FakeOrderStateMachine::class);
        $this->app->bind(OrderPricingService::class, FakeOrderPricingService::class);
        $this->app->bind(PaymentService::class, FakePaymentService::class);
        $this->app->bind(PaymentGateway::class, FakeGateway::class);
        $this->app->bind(DriverEarningsCalculator::class, FakeDriverEarningsCalculator::class);
        $this->app->bind(LoyaltyPointsService::class, FakeLoyaltyPointsService::class);
        $this->app->bind(CommissionResolver::class, FakeCommissionResolver::class);
        $this->app->bind(SettlementService::class, FakeSettlementService::class);
        $this->app->bind(ZoneResolver::class, FakeZoneResolver::class);
    }
}
