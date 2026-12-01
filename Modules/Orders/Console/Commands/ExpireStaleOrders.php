<?php

namespace Modules\Orders\Console\Commands;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Support\Actor;
use App\Support\Settings;
use Illuminate\Console\Command;
use Modules\Orders\Models\Order;

/**
 * Sweeps stale orders per contract §4 timeouts:
 *  - pending_payment older than payment.pending_expiry_minutes → cancel (system)
 *  - awaiting_laundry_accept older than laundry.accept_timeout_minutes → cancel (system)
 * Both go through OrderStateMachine so history/events/refunds fire normally.
 */
class ExpireStaleOrders extends Command
{
    protected $signature = 'orders:expire-stale';

    protected $description = 'Cancel unpaid or unaccepted orders past their contract timeouts';

    public function handle(OrderStateMachine $stateMachine): int
    {
        $paymentExpiry = Settings::int('payment.pending_expiry_minutes', 15);
        $acceptTimeout = Settings::int('laundry.accept_timeout_minutes', 15);

        $expiredPayments = Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->where('created_at', '<', now()->subMinutes($paymentExpiry))
            ->pluck('id');

        $expiredAccepts = Order::query()
            ->where('status', OrderStatus::AwaitingLaundryAccept)
            ->where('status_changed_at', '<', now()->subMinutes($acceptTimeout))
            ->pluck('id');

        foreach ($expiredPayments as $id) {
            $stateMachine->cancel((int) $id, Actor::system(), 'payment pending expiry');
        }
        foreach ($expiredAccepts as $id) {
            $stateMachine->cancel((int) $id, Actor::system(), 'laundry accept timeout');
        }

        $this->info("Expired {$expiredPayments->count()} unpaid, {$expiredAccepts->count()} unaccepted orders.");

        return self::SUCCESS;
    }
}
