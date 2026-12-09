<?php

namespace Modules\Billing\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\PaymentService;
use App\Contracts\SettlementService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Console\PromotePendingWallets;
use Modules\Billing\Listeners\RefundOnOrderCancelled;
use Modules\Billing\Listeners\SettleOrderOnOrderCompleted;
use Modules\Billing\Services\PaymentService as BillingPaymentService;
use Modules\Billing\Services\SettlementService as BillingSettlementService;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Events\OrderCompleted;
use UnexpectedValueException;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Re-bind the Phase-0 fakes: this module owns the real services.
        $this->app->bind(PaymentService::class, BillingPaymentService::class);
        $this->app->bind(SettlementService::class, BillingSettlementService::class);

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
        $this->commands([PromotePendingWallets::class]);

        // Settle orders when the Orders module completes them. OrderCompleted
        // lives in the Orders module (Codex) and may not exist yet — the
        // ::class constant is a plain string at this point, safe on a
        // missing class; the listener resolves the payload defensively.
        Event::listen(OrderCompleted::class, SettleOrderOnOrderCompleted::class);
        Event::listen(OrderCancelled::class, RefundOnOrderCancelled::class);

        // Matured payout holds become spendable. Hourly is plenty: the hold
        // is measured in hours (payout.hold_hours).
        Schedule::command('billing:promote-pending-wallets')->hourly();

        // Dedicated webhook bucket — PSP retries must not share the guest
        // throttle bucket, and signature failures still count.
        RateLimiter::for('payment-webhook', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip() ?? 'unknown');
        });
    }
}
