<?php

namespace Modules\LaundryOps\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;
use Modules\LaundryOps\Http\Resources\LaundryCycleResource;
use Modules\LaundryOps\Http\Resources\LaundryOrderResource;
use Modules\LaundryOps\Http\Resources\OrderPriceAdjustmentResource;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\LaundryOps\Services\LaundryOperationsService;
use Modules\Logistics\Http\Requests\AdvanceLaundryCycleRequest;
use Modules\Logistics\Http\Requests\CustomerAdjustmentDecisionRequest;
use Modules\Logistics\Http\Requests\LaundryAdjustmentsIndexRequest;
use Modules\Logistics\Http\Requests\LaundryOrderActionRequest;
use Modules\Logistics\Http\Requests\LaundryOrdersIndexRequest;
use Modules\Logistics\Http\Requests\OrderPriceAdjustmentRequest;
use Modules\Logistics\Http\Requests\RejectLaundryOrderRequest;
use Modules\Logistics\Http\Resources\DriverAssignmentResource;
use Modules\Logistics\Http\Resources\OrderPickupResource;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Services\DriverOperationsService;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Models\Order;

class LaundryOrderController extends Controller
{
    public function index(LaundryOrdersIndexRequest $request): AnonymousResourceCollection
    {
        $userId = $request->user()->id;
        $laundryId = Laundry::query()->where('owner_id', $userId)->value('id')
            ?? LaundryStaff::query()->where('user_id', $userId)->value('laundry_id');
        abort_if($laundryId === null, 403);
        $validated = $request->validated();
        $orders = Order::query()->where('laundry_id', $laundryId)->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->latest('id')->paginate($validated['per_page'] ?? 30);

        return LaundryOrderResource::collection($orders);
    }

    public function accept(LaundryOrderActionRequest $request, Order $order, LaundryOperationsService $operations): array
    {
        return ['data' => ['id' => $operations->accept($order->id, $request->user()->id)->id, 'status' => 'awaiting_pickup_driver']];
    }

    public function reject(RejectLaundryOrderRequest $request, Order $order, LaundryOperationsService $operations): array
    {
        $order = $operations->reject($order->id, $request->user()->id, (string) $request->validated('reason'));

        return ['data' => ['id' => $order->id, 'status' => $order->status->value]];
    }

    public function cycle(AdvanceLaundryCycleRequest $request, Order $order, LaundryOperationsService $operations): LaundryCycleResource
    {
        $validated = $request->validated();

        return new LaundryCycleResource($operations->advanceCycle($order->id, $request->user()->id, LaundryCycleStage::from($validated['stage']), $validated['note'] ?? null));
    }

    public function adjustPrice(OrderPriceAdjustmentRequest $request, Order $order, LaundryOperationsService $operations): OrderPriceAdjustmentResource
    {
        $validated = $request->validated();

        return new OrderPriceAdjustmentResource($operations->requestPriceAdjustment($order->id, $request->user()->id, $validated['actuals'], $validated['reason']));
    }

    public function adjustments(LaundryAdjustmentsIndexRequest $request, Order $order): AnonymousResourceCollection
    {
        return OrderPriceAdjustmentResource::collection(OrderPriceAdjustment::query()->where('order_id', $order->id)->latest()->paginate($request->validated('per_page', 30)));
    }

    public function receipt(LaundryOrderActionRequest $request, Order $order, DriverOperationsService $operations): OrderPickupResource
    {
        $assignment = DriverAssignment::query()->where('order_id', $order->id)->where('leg', 'pickup')->where('is_active', 1)->firstOrFail();

        return new OrderPickupResource($operations->confirmLaundryReceipt($assignment, $request->user()->id));
    }

    public function tripFeePaid(LaundryOrderActionRequest $request, DriverAssignment $assignment, DriverOperationsService $operations): DriverAssignmentResource
    {
        $this->authorize('operate', $assignment);

        return new DriverAssignmentResource($operations->confirmTripFeePaid($assignment, $request->user()->id));
    }

    public function approveAdjustment(CustomerAdjustmentDecisionRequest $request, OrderPriceAdjustment $adjustment, LaundryOperationsService $operations): OrderPriceAdjustmentResource
    {
        return new OrderPriceAdjustmentResource($operations->decidePriceAdjustment($adjustment->id, $request->user()->id, true));
    }

    public function rejectAdjustment(CustomerAdjustmentDecisionRequest $request, OrderPriceAdjustment $adjustment, LaundryOperationsService $operations): OrderPriceAdjustmentResource
    {
        return new OrderPriceAdjustmentResource($operations->decidePriceAdjustment($adjustment->id, $request->user()->id, false));
    }
}
