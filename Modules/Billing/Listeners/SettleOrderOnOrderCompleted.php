<?php

namespace Modules\Billing\Listeners;

use App\Contracts\SettlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Settles an order (cash-flow record + platform-fee wallet credit) when the
 * Orders module completes it. The OrderCompleted event class lives in the
 * Orders module (Codex) and may not exist yet — the listener is registered
 * against the ::class constant string in BillingServiceProvider, which is
 * safe on a missing class, and reads the payload defensively
 * (orderId ?? id) until the event shape is final.
 */
class SettleOrderOnOrderCompleted implements ShouldQueue
{
    use Queueable;

    public function __construct(private SettlementService $settlements) {}

    public function handle(object $event): void
    {
        $orderId = $event->orderId ?? $event->id ?? null;

        if (is_int($orderId) || (is_string($orderId) && ctype_digit($orderId))) {
            $this->settlements->settle((int) $orderId);
        }
    }
}
