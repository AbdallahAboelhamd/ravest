<?php

namespace Modules\Orders\Listeners;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Events\PaymentFailed;
use Modules\Orders\Models\Order;

class PaymentFailedListener
{
    public function __construct(private readonly OrderStateMachine $stateMachine) {}

    public function handle(PaymentFailed $event): void
    {
        if ($event->type !== 'charge') {
            return;
        }

        DB::transaction(function () use ($event): void {
            $order = Order::query()->lockForUpdate()->find($event->orderId);
            if ($order?->status === OrderStatus::PendingPayment) {
                $this->stateMachine->cancel($order->id, Actor::system(), 'Platform-fee payment failed.');
            }
        });
    }
}
