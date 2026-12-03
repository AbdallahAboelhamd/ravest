<?php

namespace App\Support\Fakes;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Support\Actor;
use Modules\Orders\Models\Order;

class FakeOrderStateMachine implements OrderStateMachine
{
    use PendingImplementation;

    public function transition(int $orderId, OrderStatus $to, Actor $actor, ?string $note = null, array $context = []): Order
    {
        $this->pending('Agent Codex (Orders)');
    }

    public function can(Order $order, OrderStatus $to, Actor $actor): bool
    {
        $this->pending('Agent Codex (Orders)');
    }

    public function cancel(int $orderId, Actor $actor, string $reason): Order
    {
        $this->pending('Agent Codex (Orders)');
    }

    public function forceTransition(int $orderId, OrderStatus $to, Actor $actor, string $reason): Order
    {
        $this->pending('Agent Codex (Orders)');
    }
}
