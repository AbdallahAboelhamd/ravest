<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\PaymentFailed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Models\Payment;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Models\Order;

class PaymentEventListenerTest extends OrderTestCase
{
    public function test_platform_fee_confirmation_advances_order_through_paid_states(): void
    {
        $order = Order::factory()->create(['platform_fee' => '3.00']);

        Event::dispatch(new PaymentConfirmed(15, $order->id, 'charge', Money::of('3.00')));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::AwaitingLaundryAccept->value,
            'payment_status' => OrderPaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_status' => 'created']);
    }

    public function test_failed_charge_cancels_pending_order(): void
    {
        $order = Order::factory()->create();

        Event::dispatch(new PaymentFailed(16, $order->id, 'charge', 'declined'));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function test_partial_refund_does_not_mark_platform_fee_refunded(): void
    {
        $order = Order::factory()->create(['payment_status' => OrderPaymentStatus::Paid, 'platform_fee' => '3.00']);
        Payment::factory()->create([
            'order_id' => $order->id, 'type' => PaymentType::Refund,
            'status' => PaymentStatus::Paid, 'amount' => '1.00',
        ]);

        Event::dispatch(new RefundIssued(17, $order->id, Money::of('1.00')));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'payment_status' => 'paid']);
    }
}
