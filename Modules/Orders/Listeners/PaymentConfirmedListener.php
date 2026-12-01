<?php

namespace Modules\Orders\Listeners;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Support\Actor;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Models\Order;

class PaymentConfirmedListener
{
    public function __construct(private readonly OrderStateMachine $stateMachine) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->type !== 'charge') {
            return;
        }

        DB::transaction(function () use ($event): void {
            $order = Order::query()->lockForUpdate()->find($event->orderId);
            if ($order === null) {
                return;
            }
            if (! Money::of((string) $order->platform_fee)->equals($event->amount)) {
                Log::warning('Platform-fee confirmation amount mismatch.', ['order_id' => $order->id, 'payment_id' => $event->paymentId]);

                return;
            }
            if ($order->status !== OrderStatus::PendingPayment) {
                return;
            }

            $order->payment_status = OrderPaymentStatus::Paid;
            $order->platform_fee_paid_at = now();
            $order->save();
            $this->stateMachine->transition($order->id, OrderStatus::Created, Actor::system(), 'Platform fee confirmed.');
            $this->stateMachine->transition($order->id, OrderStatus::AwaitingLaundryAccept, Actor::system(), 'Payment confirmed.');
        });
    }
}
