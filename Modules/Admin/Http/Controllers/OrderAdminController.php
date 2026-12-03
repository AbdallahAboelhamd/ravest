<?php

namespace Modules\Admin\Http\Controllers;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use App\Support\Actor;
use App\Support\Audit;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\AdminCancelOrderRequest;
use Modules\Admin\Http\Requests\AdminForceTransitionRequest;
use Modules\Admin\Http\Requests\AdminRefundOrderRequest;
use Modules\Admin\Http\Resources\AdminOrderResource;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\PaymentService;
use Modules\Engagement\Models\Complaint;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Enums\PriceAdjustmentStatus;
use Modules\Orders\Exceptions\OrderCancellationNotAllowed;
use Modules\Orders\Models\Order;
use RuntimeException;

class OrderAdminController extends Controller
{
    public function __construct(
        private OrderStateMachine $stateMachine,
        private PaymentService $payments,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->with(['customer:id,name,email,phone', 'laundry:id,name_ar,name_en,status'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->string('payment_status')->toString()))
            ->when($request->filled('laundry_id'), fn ($q) => $q->where('laundry_id', $request->integer('laundry_id')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('to')))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($inner) => $inner
                    ->where('order_number', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->orderByDesc('id')
            ->paginate(20);

        return AdminOrderResource::collection($orders);
    }

    /**
     * Stuck-orders board: live orders past their expected milestone, each
     * flagged with a machine reason. Thresholds live in settings.
     */
    public function stuck(): JsonResponse
    {
        $driverWait = Settings::int('orders.stuck_driver_wait_minutes', 15);
        $readyWait = Settings::int('orders.stuck_ready_wait_minutes', 30);
        $deliveryWait = Settings::int('orders.stuck_out_for_delivery_minutes', 120);
        $paymentExpiry = Settings::int('payment.pending_expiry_minutes', 15);
        $acceptTimeout = Settings::int('laundry.accept_timeout_minutes', 15);
        $adjustmentHours = Settings::int('orders.stuck_adjustment_hours', 24);

        $orders = Order::query()
            ->with(['customer:id,name,email', 'laundry:id,name_ar,name_en'])
            ->whereIn('status', [
                OrderStatus::PendingPayment,
                OrderStatus::AwaitingLaundryAccept,
                OrderStatus::AwaitingPickupDriver,
                OrderStatus::AwaitingDeliveryDriver,
                OrderStatus::Washing,
                OrderStatus::Ironing,
                OrderStatus::Ready,
                OrderStatus::OutForDelivery,
            ])
            ->get()
            ->map(function (Order $order) use ($driverWait, $readyWait, $deliveryWait, $paymentExpiry, $acceptTimeout): ?array {
                $changedAt = $order->status_changed_at ?? $order->created_at;
                $ageMinutes = (int) $changedAt->diffInMinutes(now());

                $reason = match ($order->status) {
                    OrderStatus::PendingPayment => $ageMinutes > $paymentExpiry ? 'payment_expired_unswept' : null,
                    OrderStatus::AwaitingLaundryAccept => $ageMinutes > $acceptTimeout ? 'laundry_accept_timeout_unswept' : null,
                    OrderStatus::AwaitingPickupDriver, OrderStatus::AwaitingDeliveryDriver => $ageMinutes > $driverWait ? 'awaiting_driver_assignment' : null,
                    OrderStatus::Washing, OrderStatus::Ironing => $order->estimated_ready_at !== null && $order->estimated_ready_at->isPast() ? 'washing_past_estimated_ready' : null,
                    OrderStatus::Ready => $ageMinutes > $readyWait ? 'ready_awaiting_delivery_driver' : null,
                    OrderStatus::OutForDelivery => $ageMinutes > $deliveryWait ? 'delivery_overdue' : null,
                    default => null,
                };

                if ($reason === null) {
                    return null;
                }

                return [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status->value,
                    'stuck_reason' => $reason,
                    'minutes_in_status' => $ageMinutes,
                    'customer' => $order->customer?->only(['id', 'name', 'email']),
                    'laundry' => $order->laundry?->only(['id', 'name_ar', 'name_en']),
                    'cash_amount_due' => $order->cash_amount_due,
                    'total' => $order->total,
                ];
            })
            ->filter()
            ->values();

        $pendingAdjustments = OrderPriceAdjustment::query()
            ->where('status', PriceAdjustmentStatus::PendingCustomer)
            ->where('created_at', '<', now()->subHours($adjustmentHours))
            ->with('order:id,order_number,status,customer_id,laundry_id', 'order.customer:id,name,email', 'order.laundry:id,name_ar')
            ->latest('id')
            ->get()
            ->map(fn ($adj) => [
                'adjustment_id' => $adj->id,
                'order_id' => $adj->order_id,
                'order_number' => $adj->order?->order_number,
                'old_total' => $adj->old_total,
                'new_total' => $adj->new_total,
                'reason' => $adj->reason,
                'hours_pending' => (int) $adj->created_at->diffInHours(now()),
                'customer' => $adj->order?->customer?->only(['id', 'name', 'email']),
                'laundry' => $adj->order?->laundry?->only(['id', 'name_ar']),
            ]);

        return response()->json([
            'data' => [
                'orders' => $orders,
                'pending_price_adjustments' => $pendingAdjustments,
            ],
        ]);
    }

    public function show(Order $order): AdminOrderResource
    {
        $order->load([
            'customer:id,name,email,phone',
            'laundry:id,name_ar,name_en,status',
            'items',
            'extras',
            'statusHistory',
            'assignments.driver.user:id,name',
            'pickup',
            'delivery',
            'priceAdjustments',
        ]);

        $order->setRelation('payments', Payment::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get());
        $order->setRelation('settlement', OrderSettlement::query()->where('order_id', $order->id)->first());
        $order->setRelation('complaints', Complaint::query()->where('order_id', $order->id)->latest('id')->get());

        return new AdminOrderResource($order);
    }

    /**
     * Administrative cancel — allowed from any non-final state by the state
     * machine; triggers the platform-fee refund listener automatically.
     */
    public function cancel(AdminCancelOrderRequest $request, Order $order): AdminOrderResource
    {
        try {
            $cancelled = $this->stateMachine->cancel(
                $order->id,
                Actor::admin((int) $request->user()->id),
                $request->validated('reason'),
            );
        } catch (OrderCancellationNotAllowed) {
            abort(409, 'Order cannot be cancelled in its current status.');
        }

        Audit::record('order.admin_cancelled', $order, ['status' => $order->status->value],
            ['status' => $cancelled->status->value, 'reason' => $request->validated('reason')]);

        return new AdminOrderResource($cancelled->load(['customer:id,name,email', 'laundry:id,name_ar,name_en']));
    }

    /**
     * Super-admin manual transition for stuck orders — bypasses the
     * transition table; `admin` role only (admin_staff excluded by both the
     * permission and the service-level role check).
     */
    public function forceTransition(AdminForceTransitionRequest $request, Order $order): AdminOrderResource
    {
        $to = OrderStatus::from($request->validated('to'));

        $updated = $this->stateMachine->forceTransition(
            $order->id,
            $to,
            Actor::admin((int) $request->user()->id),
            $request->validated('reason'),
        );

        Audit::record('order.force_transition', $order, ['status' => $order->status->value],
            ['status' => $updated->status->value, 'reason' => $request->validated('reason')]);

        return new AdminOrderResource($updated->load(['customer:id,name,email', 'laundry:id,name_ar,name_en']));
    }

    /**
     * Queue a platform-fee refund (full remaining balance when amount omitted).
     * Cash amounts between customer/driver/laundry never flow through here.
     */
    public function refund(AdminRefundOrderRequest $request, Order $order): JsonResponse
    {
        /** @var Payment|null $parent */
        $parent = Payment::query()
            ->where('order_id', $order->id)
            ->where('type', PaymentType::Charge)
            ->where('status', PaymentStatus::Paid)
            ->orderByDesc('paid_at')
            ->first();

        abort_if($parent === null, 422, 'No paid platform-fee charge found for this order — nothing to refund.');

        $remaining = Money::of((string) $parent->amount)->sub(Money::of((string) ($parent->refunded_amount ?? '0')));
        $amount = $request->filled('amount')
            ? Money::of((string) $request->validated('amount'))
            : $remaining;

        if ($amount->greaterThan($remaining) || $amount->isZero() || $amount->isNegative()) {
            abort(422, "Refund amount must be between 0.01 and {$remaining->toString()}.");
        }

        $reason = RefundReason::from($request->validated('reason'));

        try {
            $this->payments->refund($order->id, $amount, $reason);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        Audit::record('order.refund_requested', $order, null,
            ['amount' => $amount->toString(), 'reason' => $reason->value]);

        return response()->json([
            'data' => [
                'order_id' => $order->id,
                'refund_amount' => $amount->toString(),
                'reason' => $reason->value,
                'status' => 'queued',
            ],
        ], 202);
    }
}
