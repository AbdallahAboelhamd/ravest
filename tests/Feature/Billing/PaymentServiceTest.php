<?php

namespace Tests\Feature\Billing;

use App\Enums\RefundReason;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Billing\Events\RefundIssued;
use Modules\Billing\Jobs\ProcessRefundJob;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\PaymentService;
use Modules\Orders\Database\Factories\OrderFactory;
use Modules\Orders\Enums\OrderPaymentStatus;
use Modules\Orders\Models\Order;
use RuntimeException;

class PaymentServiceTest extends BillingTestCase
{
    public function test_initiate_charge_creates_paid_platform_fee_payment(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create(['platform_fee' => '3.00']);

        $intent = app(PaymentService::class)->initiateCharge($order->id);

        $payment = $intent->paymentId ? Payment::find($intent->paymentId) : null;

        $this->assertNotNull($payment);
        $this->assertSame(PaymentType::Charge->value, $payment->type->value);
        $this->assertSame('3.00', (string) $payment->amount);
        $this->assertSame(PaymentStatus::Paid->value, $payment->status->value);
        $this->assertNotNull($payment->paid_at);
        $this->assertNotNull($payment->gateway_ref);
        $this->assertSame('fake', $payment->gateway);

        Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $e) => $e->paymentId === $payment->id
            && $e->orderId === $order->id
            && $e->type === 'charge'
            && $e->amount->toString() === '3.00');
    }

    public function test_initiate_charge_is_idempotent_per_order(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $order = OrderFactory::new()->create();

        $first = app(PaymentService::class)->initiateCharge($order->id);
        $second = app(PaymentService::class)->initiateCharge($order->id);

        $this->assertSame($first->paymentId, $second->paymentId);
        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->count());
    }

    public function test_initiate_charge_rejects_unknown_order(): void
    {
        $this->expectException(RuntimeException::class);

        app(PaymentService::class)->initiateCharge(999999);
    }

    public function test_refund_is_queued_not_executed_inline(): void
    {
        Queue::fake();

        $order = OrderFactory::new()->create();

        app(PaymentService::class)->refund($order->id, Money::of('3.00'), RefundReason::OrderCancelled);

        Queue::assertPushed(ProcessRefundJob::class, fn (ProcessRefundJob $job) => $job->orderId === $order->id
            && $job->amount->toString() === '3.00'
            && $job->reason === RefundReason::OrderCancelled);
    }

    public function test_execute_refund_creates_refund_payment_and_updates_parent(): void
    {
        Event::fake();

        $order = OrderFactory::new()->create();
        $parent = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
        ]);

        $service = app(PaymentService::class);
        $refund = $service->executeRefund($order->id, Money::of('1.50'), RefundReason::Complaint, 7);

        $this->assertSame(PaymentType::Refund->value, $refund->type->value);
        $this->assertSame('1.50', (string) $refund->amount);
        $this->assertSame($parent->id, $refund->parent_payment_id);

        $this->assertSame('1.50', (string) $parent->fresh()->refunded_amount);

        Event::assertDispatched(RefundIssued::class);
    }

    public function test_execute_refund_rejects_amount_exceeding_platform_fee(): void
    {
        $order = OrderFactory::new()->create();
        Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
        ]);

        $this->expectException(RuntimeException::class);

        app(PaymentService::class)->executeRefund($order->id, Money::of('5.00'), RefundReason::OrderCancelled, null);
    }

    public function test_execute_refund_rejects_over_refund_beyond_cumulative_limit(): void
    {
        $order = OrderFactory::new()->create();
        $parent = Payment::factory()->paid()->create([
            'order_id' => $order->id,
            'type' => PaymentType::Charge,
            'amount' => '3.00',
            'refunded_amount' => '2.00',
        ]);

        $this->expectException(RuntimeException::class);

        app(PaymentService::class)->executeRefund($order->id, Money::of('1.01'), RefundReason::OrderCancelled, null);
    }

    public function test_execute_refund_without_paid_charge_throws(): void
    {
        $order = OrderFactory::new()->create();

        $this->expectException(RuntimeException::class);

        app(PaymentService::class)->executeRefund($order->id, Money::of('1.00'), RefundReason::OrderCancelled, null);
    }

    public function test_order_reads_do_not_write_orders_table(): void
    {
        // Guard the hard rule: charging never mutates orders.* (Codex owns it;
        // it updates payment_status from our events).
        $order = OrderFactory::new()->create(['payment_status' => OrderPaymentStatus::Pending]);
        Event::fake([PaymentConfirmed::class]);

        app(PaymentService::class)->initiateCharge($order->id);

        Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $event): bool => $event->orderId === $order->id);

        $this->assertSame(
            OrderPaymentStatus::Pending->value,
            (string) Order::query()->find($order->id)->payment_status->value,
        );
    }
}
