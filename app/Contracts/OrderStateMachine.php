<?php

namespace App\Contracts;

use App\Enums\OrderStatus;
use App\Support\Actor;
use Modules\Orders\Models\Order;

interface OrderStateMachine
{
    /**
     * Lock the order row, verify the transition table and actor permission,
     * write order_status_history, update status + timestamps, and dispatch
     * OrderStatusChanged after commit.
     */
    public function transition(int $orderId, OrderStatus $to, Actor $actor, ?string $note = null, array $context = []): Order;

    public function can(Order $order, OrderStatus $to, Actor $actor): bool;

    /** Cancel applying the cancellation rule for the actor. Emits OrderCancelled. */
    public function cancel(int $orderId, Actor $actor, string $reason): Order;

    /**
     * Super-admin override: move an order to any operational state regardless
     * of the transition table. Restricted to the `admin` role (not
     * admin_staff). Reason is mandatory and lands in the status history.
     */
    public function forceTransition(int $orderId, OrderStatus $to, Actor $actor, string $reason): Order;
}
