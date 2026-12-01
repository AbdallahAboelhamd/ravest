<?php

namespace Modules\Orders\Http\Controllers;

use App\Contracts\OrderStateMachine;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Orders\Http\Requests\CancelOrderRequest;
use Modules\Orders\Http\Requests\StoreOrderRequest;
use Modules\Orders\Http\Resources\OrderResource;
use Modules\Orders\Http\Resources\OrderTrackingResource;
use Modules\Orders\Models\Order;
use Modules\Orders\Services\OrderCreationService;

class CustomerOrderController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->where('customer_id', request()->user()->id)
            ->with('laundry:id,name_ar')
            ->latest('id')
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        return new OrderResource(
            $order->load(['items', 'extras', 'statusHistory', 'laundry:id,name_ar']),
        );
    }

    public function cancel(CancelOrderRequest $request, Order $order, OrderStateMachine $stateMachine): OrderResource
    {
        $this->authorize('view', $order);

        $cancelled = $stateMachine->cancel(
            $order->id,
            Actor::customer((int) $request->user()->id),
            (string) ($request->validated('reason') ?? 'customer request'),
        );

        return new OrderResource($cancelled->load('statusHistory'));
    }

    public function tracking(Order $order): OrderTrackingResource
    {
        $this->authorize('view', $order);

        return new OrderTrackingResource(
            $order->load([
                'laundry:id,name_ar',
                'statusHistory',
                'assignments.driver.user:id,name',
                'assignments.locations' => fn ($q) => $q->latest('recorded_at')->limit(1),
            ]),
        );
    }

    public function store(StoreOrderRequest $request, OrderCreationService $orders): JsonResponse
    {
        $result = $orders->create((int) $request->user()->id, (string) $request->idempotencyKey(), $request->validated());

        return response()->json([
            'data' => (new OrderResource($result['order']))->resolve(),
            'payment' => [
                'payment_id' => $result['payment']->paymentId ?: null,
                'checkout_url' => $result['payment']->checkoutUrl ?: null,
            ],
        ], 201)->header('Idempotency-Key', (string) $request->idempotencyKey());
    }
}
