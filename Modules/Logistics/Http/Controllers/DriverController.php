<?php

namespace Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Http\Requests\AdminReassignDriverRequest;
use Modules\Logistics\Http\Requests\DriverAssignmentStatusRequest;
use Modules\Logistics\Http\Requests\DriverDeliveryRequest;
use Modules\Logistics\Http\Requests\DriverJobsIndexRequest;
use Modules\Logistics\Http\Requests\DriverLocationRequest;
use Modules\Logistics\Http\Requests\DriverOfferDecisionRequest;
use Modules\Logistics\Http\Requests\DriverOnboardRequest;
use Modules\Logistics\Http\Requests\DriverPickupHandoverRequest;
use Modules\Logistics\Http\Requests\DriverPickupRequest;
use Modules\Logistics\Http\Requests\UpdateDriverAvailabilityRequest;
use Modules\Logistics\Http\Requests\UpdateDriverProfileRequest;
use Modules\Logistics\Http\Resources\DriverAssignmentResource;
use Modules\Logistics\Http\Resources\DriverJobOfferResource;
use Modules\Logistics\Http\Resources\DriverLocationResource;
use Modules\Logistics\Http\Resources\OrderDeliveryResource;
use Modules\Logistics\Http\Resources\OrderPickupResource;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Services\DispatchService;
use Modules\Logistics\Services\DriverOperationsService;
use Modules\Orders\Models\Order;

class DriverController extends Controller
{
    public function assignments(DriverJobsIndexRequest $request): AnonymousResourceCollection
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();

        $query = $driver->assignments()
            ->with('order.laundry')
            ->latest('id');

        if ($request->query('scope') === 'active') {
            $query->whereIn('status', [
                DriverAssignmentStatus::Assigned->value,
                DriverAssignmentStatus::EnRoute->value,
                DriverAssignmentStatus::Arrived->value,
            ]);
        } elseif ($request->query('scope') === 'completed') {
            $query->where('status', DriverAssignmentStatus::Completed->value);
        }

        return DriverAssignmentResource::collection($query->paginate($request->validated('per_page', 20)));
    }

    public function stats(DriverJobsIndexRequest $request): array
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();

        $assignments = $driver->assignments();

        return ['data' => [
            'availability' => $driver->availability,
            'rating_avg' => $driver->rating_avg,
            'rating_count' => $driver->rating_count,
            'completed_orders' => (clone $assignments)->where('status', DriverAssignmentStatus::Completed->value)->count(),
            'active_assignments' => (clone $assignments)->whereIn('status', [
                DriverAssignmentStatus::Assigned->value,
                DriverAssignmentStatus::EnRoute->value,
                DriverAssignmentStatus::Arrived->value,
            ])->count(),
            'available_offers' => $driver->jobOffers()
                ->where('status', 'sent')
                ->where('expires_at', '>', now())
                ->count(),
            'today_earnings' => number_format((float) (clone $assignments)
                ->where('status', DriverAssignmentStatus::Completed->value)
                ->whereDate('completed_at', today())
                ->sum('trip_fee_snapshot'), 2, '.', ''),
            'total_earnings' => number_format((float) (clone $assignments)
                ->where('status', DriverAssignmentStatus::Completed->value)
                ->sum('trip_fee_snapshot'), 2, '.', ''),
        ]];
    }

    public function onboard(DriverOnboardRequest $request): array
    {
        $user = $request->user();
        abort_if(Driver::query()->where('user_id', $user->id)->exists(), 409, 'Driver profile already exists.');

        $driver = Driver::query()->create([
            'user_id' => $user->id,
            'vehicle_type' => $request->validated('vehicle_type'),
            'plate_number' => $request->validated('plate_number'),
            'status' => 'pending',
            'availability' => 'offline',
        ]);

        return ['data' => [
            'id' => $driver->id,
            'status' => $driver->status->value,
            'vehicle_type' => $driver->vehicle_type->value,
            'plate_number' => $driver->plate_number,
        ]];
    }

    public function updateProfile(UpdateDriverProfileRequest $request): array
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->safe()->only(['vehicle_type', 'plate_number']);
        $old = $driver->only(array_keys($data));

        $driver->update($data);
        Audit::record('driver.profile_updated', $driver, $old, $driver->only(array_keys($data)));

        return ['data' => [
            'id' => $driver->id,
            'status' => $driver->status->value,
            'vehicle_type' => $driver->vehicle_type->value,
            'plate_number' => $driver->plate_number,
        ]];
    }

    public function earnings(DriverJobsIndexRequest $request): array
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();

        $completed = $driver->assignments()->where('status', DriverAssignmentStatus::Completed->value);
        $sum = fn ($query): string => number_format((float) $query->sum('trip_fee_snapshot'), 2, '.', '');

        $recent = (clone $completed)->with('order')->latest('completed_at')->latest('id')->limit(10)->get()
            ->map(fn (DriverAssignment $a): array => [
                'id' => $a->id,
                'order_number' => $a->order?->order_number,
                'leg' => $a->leg->value,
                'amount' => $a->trip_fee_snapshot,
                'completed_at' => $a->completed_at?->toIso8601String(),
            ])->all();

        return ['data' => [
            // Cash model: the driver keeps leg fees in cash at pickup — there
            // is no platform-held balance, so "available" = lifetime earned.
            'balance_available' => $sum(clone $completed),
            'earnings' => [
                'today' => $sum((clone $completed)->whereDate('completed_at', today())),
                'week' => $sum((clone $completed)->where('completed_at', '>=', now()->startOfWeek())),
                'month' => $sum((clone $completed)->where('completed_at', '>=', now()->startOfMonth())),
                'total' => $sum(clone $completed),
            ],
            'avg_trip_fare' => number_format((float) ((clone $completed)->avg('trip_fee_snapshot') ?? 0), 2, '.', ''),
            // Completed orders = distinct orders (each order has 2 legs).
            'completed_orders' => (clone $completed)->distinct()->count('order_id'),
            'recent_transactions' => $recent,
        ]];
    }

    public function jobs(DriverJobsIndexRequest $request): AnonymousResourceCollection
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();

        return DriverJobOfferResource::collection($driver->jobOffers()->where('status', 'sent')->where('expires_at', '>', now())->with(['order.laundry'])->latest('sent_at')->paginate($request->validated('per_page', 30)));
    }

    public function acceptOffer(DriverOfferDecisionRequest $request, DriverJobOffer $offer, DispatchService $dispatch): DriverAssignmentResource
    {
        return new DriverAssignmentResource($dispatch->accept($offer->id, $request->user()->id));
    }

    public function rejectOffer(DriverOfferDecisionRequest $request, DriverJobOffer $offer, DriverOperationsService $operations): DriverJobOfferResource
    {
        return new DriverJobOfferResource($operations->rejectOffer($offer, $request->user()->id));
    }

    public function availability(UpdateDriverAvailabilityRequest $request, DriverOperationsService $operations): array
    {
        $driver = $operations->setAvailability($request->user()->id, $request->validated('availability'));

        return ['data' => ['availability' => $driver->availability]];
    }

    public function location(DriverLocationRequest $request, DriverOperationsService $operations): DriverLocationResource
    {
        $validated = $request->validated();

        return new DriverLocationResource($operations->ping($request->user()->id, (string) $validated['lat'], (string) $validated['lng']));
    }

    public function assignmentStatus(DriverAssignmentStatusRequest $request, DriverAssignment $assignment, DriverOperationsService $operations): DriverAssignmentResource
    {
        return new DriverAssignmentResource($operations->advanceAssignment($assignment, DriverAssignmentStatus::from($request->validated('status')), $request->user()->id));
    }

    public function pickup(DriverPickupRequest $request, DriverAssignment $assignment, DriverOperationsService $operations): OrderPickupResource
    {
        return new OrderPickupResource($operations->collectCashAndVerifyPickup($assignment, $request->user()->id, $request->validated('code')));
    }

    public function handover(DriverPickupHandoverRequest $request, DriverAssignment $assignment, DriverOperationsService $operations): OrderPickupResource
    {
        $validated = $request->validated();
        if (isset($validated['photos'])) {
            $photoPaths = [];
            foreach ($validated['photos'] as $photo) {
                $path = Storage::disk('local')->putFile('driver-pickups', $photo);
                abort_if($path === false, 500, 'Unable to store a pickup photo.');
                $photoPaths[] = $path;
            }
            $validated['photos'] = $photoPaths;
        }

        return new OrderPickupResource($operations->handPickupToLaundry($assignment, $request->user()->id, $validated));
    }

    public function deliver(DriverDeliveryRequest $request, DriverAssignment $assignment, DriverOperationsService $operations): OrderDeliveryResource
    {
        $validated = $request->validated();
        $signaturePath = isset($validated['signature'])
            ? Storage::disk('local')->putFile('driver-deliveries', $validated['signature'])
            : null;
        abort_if($signaturePath === false, 500, 'Unable to store the delivery signature.');

        return new OrderDeliveryResource($operations->deliver($assignment, $request->user()->id, (string) ($validated['code'] ?? ''), $signaturePath));
    }

    public function reassign(AdminReassignDriverRequest $request, Order $order, DispatchService $dispatch): DriverAssignmentResource
    {
        $this->authorize('orders.reassign');
        $assignment = DriverAssignment::query()->where('order_id', $order->id)->findOrFail($request->validated('assignment_id'));
        $driver = Driver::query()->findOrFail($request->validated('driver_id'));

        return new DriverAssignmentResource($dispatch->reassign($assignment, $driver, $request->user()->id));
    }
}
