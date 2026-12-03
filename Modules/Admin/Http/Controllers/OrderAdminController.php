<?php

namespace Modules\Admin\Http\Controllers;

use App\Contracts\OrderStateMachine;
use App\Enums\RefundReason;
use App\Support\Actor;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\AdminCancelOrderRequest;
use Modules\Admin\Http\Requests\AdminRefundOrderRequest;
use Modules\Admin\Http\Resources\AdminOrderResource;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\PaymentService;
use Modules\Engagement\Models\Complaint;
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
