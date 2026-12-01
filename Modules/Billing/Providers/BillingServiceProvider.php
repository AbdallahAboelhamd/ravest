<?php

namespace Modules\Billing\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\PaymentService;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Services\PaymentService as BillingPaymentService;
use UnexpectedValueException;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Re-bind the Phase-0 fake: this module owns the real PaymentService.
        $this->app->bind(PaymentService::class, BillingPaymentService::class);

        // Gateway is config-swappable (module-contracts.md §5.3). Credentials
        // live in .env only — never in settings or code.
        $this->app->singleton(PaymentGateway::class, function ($app) {
            $name = config('payments.gateway', 'fake');
            $class = config("payments.gateways.$name");

            if ($class === null || ! class_exists($class)) {
                throw new UnexpectedValueException("Unknown payment gateway [{$name}] — check config/payments.php and PAYMENT_GATEWAY env.");
            }

            return $app->make($class);
        });
    }

    public function boot(): void
    {
        //
    }
}
