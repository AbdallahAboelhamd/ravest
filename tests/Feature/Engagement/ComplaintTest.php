<?php

namespace Tests\Feature\Engagement;

use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Services\SettlementService;
use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Engagement\Events\ComplaintResolved;
use Modules\Engagement\Models\Complaint;
use Modules\Engagement\Services\ComplaintService;
use Modules\Orders\Models\Order;
use RuntimeException;

class ComplaintTest extends EngagementTestCase
{
    private ComplaintService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ComplaintService::class);
    }

    private function chargeFor(Order $order, string $amount): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'user_id' => $order->customer_id,
            'type' => PaymentType::Charge,
            'gateway' => 'fake',
            'amount' => $amount,
            'currency' => 'SAR',
            'status' => PaymentStatus::Paid,
            'gateway_ref' => 'fake-charge-'.$order->id,
            'paid_at' => now(),
        ]);
    }

    public function test_customer_opens_a_complaint_on_their_own_order(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", [
                'category' => 'damaged_items',
                'description' => 'Two shirts came back stained.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(1, Complaint::where('user_id', $customer->id)->where('order_id', $order->id)->count());
    }

    public function test_customer_cannot_complain_about_another_users_order(): void
    {
        $customer = $this->makeCustomer();
        $other = $this->makeCustomer();
        $order = $this->makeOrder($other);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", [
                'category' => 'damaged_items',
                'description' => 'Not mine.',
            ])
            ->assertForbidden();

        $this->assertSame(0, Complaint::count());
    }

    public function test_resolve_with_refund_issues_the_refund_and_reverses_the_settlement(): void
    {
        Event::fake([ComplaintResolved::class]);
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer, ['platform_fee' => '3.00']);
        $this->chargeFor($order, '3.00');

        $complaint = $this->service->open($order->id, $customer->id, 'damaged_items', 'Damaged.');
        app(SettlementService::class)->settle($order->id);

        $resolved = $this->service->resolve($complaint->id, 'Full refund granted.', 'laundry', Money::of('3.00'), 1);

        $this->assertSame(ComplaintStatus::Resolved, $resolved->status);
        $this->assertSame('laundry', $resolved->liability);
        $this->assertNotNull($resolved->refund_payment_id);

        // Refund payment recorded against the complaint.
        $refund = Payment::find($resolved->refund_payment_id);
        $this->assertSame('refund', $refund->type->value);
        $this->assertSame('3.00', (string) $refund->amount);

        // Platform-fee clawback: the pending credit from the settlement is gone.
        $wallet = Wallet::where('owner_type', 'platform')->sole();
        $this->assertSame('0.00', (string) $wallet->pending_balance);
        $this->assertSame('0.00', (string) $wallet->available_balance);

        $settlement = OrderSettlement::where('order_id', $order->id)->sole();
        $this->assertSame('reversed', $settlement->status);

        Event::assertDispatched(ComplaintResolved::class, fn (ComplaintResolved $e) => $e->complaintId === $complaint->id
            && $e->orderId === $order->id
            && $e->liability === 'laundry'
            && $e->refundAmount->toString() === '3.00');
    }

    public function test_resolve_without_refund_touches_no_money(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);

        $complaint = $this->service->open($order->id, $customer->id, 'late_delivery', 'Late.');
        $resolved = $this->service->resolve($complaint->id, 'Apologised.', 'none', Money::zero(), 1);

        $this->assertSame(ComplaintStatus::Resolved, $resolved->status);
        $this->assertNull($resolved->refund_payment_id);
        $this->assertSame(0, Payment::where('type', 'refund')->count());
    }

    public function test_a_complaint_can_only_be_resolved_once(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);
        $complaint = $this->service->open($order->id, $customer->id, 'late_delivery', 'Late.');
        $this->service->resolve($complaint->id, 'Resolved.', 'none', Money::zero(), 1);

        $this->expectException(RuntimeException::class);
        $this->service->resolve($complaint->id, 'Again.', 'none', Money::zero(), 1);
    }

    public function test_reject_closes_without_money_movement(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);
        $complaint = $this->service->open($order->id, $customer->id, 'late_delivery', 'Late.');

        $rejected = $this->service->reject($complaint->id, 'Outside policy.', 1);

        $this->assertSame(ComplaintStatus::Rejected, $rejected->status);
        $this->assertNull($rejected->refund_payment_id);
    }
}
