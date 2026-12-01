<?php

namespace Modules\Logistics\Services;

use App\Contracts\DriverEarningsCalculator;
use App\Contracts\OrderStateMachine;
use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Enums\DriverDocumentType;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Logistics\Events\DriverAssignmentCancelled;
use Modules\Logistics\Events\DriverLegCompleted;
use Modules\Logistics\Events\DriverLocationUpdated;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Models\DriverLocation;
use Modules\Logistics\Models\OrderDelivery;
use Modules\Logistics\Models\OrderPickup;
use Modules\Orders\Models\Order;

class DriverOperationsService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly DriverEarningsCalculator $earnings,
        private readonly DispatchService $dispatch,
    ) {}

    public function setAvailability(int $userId, string $availability): Driver
    {
        $driver = Driver::query()->where('user_id', $userId)->firstOrFail();
        if (! in_array($availability, ['online', 'offline'], true)) {
            throw ValidationException::withMessages(['availability' => 'Availability must be online or offline.']);
        }
        if ($availability === 'online') {
            if ($driver->status->value !== 'approved') {
                throw ValidationException::withMessages(['availability' => 'Only approved drivers can go online.']);
            }
            foreach (DriverDocumentType::cases() as $type) {
                if (! $driver->documents()->where('type', $type->value)->where('status', 'approved')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
                    throw ValidationException::withMessages(['availability' => 'All required driver documents must be approved and valid.']);
                }
            }
        }

        $driver->update(['availability' => $availability]);

        return $driver->refresh();
    }

    public function ping(int $userId, string $lat, string $lng): DriverLocation
    {
        return DB::transaction(function () use ($userId, $lat, $lng): DriverLocation {
            $driver = Driver::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            $assignment = $driver->assignments()->where('is_active', 1)->whereIn('status', [DriverAssignmentStatus::Assigned, DriverAssignmentStatus::EnRoute, DriverAssignmentStatus::Arrived])->latest('id')->first();
            if ($assignment === null) {
                throw ValidationException::withMessages(['location' => 'An active assignment is required to send location.']);
            }
            $latest = $driver->locations()->latest('recorded_at')->first();
            if ($latest !== null && $latest->recorded_at->gt(now()->subSeconds(30))) {
                throw ValidationException::withMessages(['location' => 'Location updates are limited to one every 30 seconds.']);
            }

            $location = $driver->locations()->create(['driver_assignment_id' => $assignment->id, 'lat' => $lat, 'lng' => $lng, 'recorded_at' => now()]);
            $driver->update(['last_lat' => $lat, 'last_lng' => $lng, 'last_seen_at' => now()]);

            Event::dispatch(new DriverLocationUpdated(
                orderId: $assignment->order_id,
                leg: $assignment->leg->value,
                driverId: $driver->id,
                lat: $lat,
                lng: $lng,
                recordedAt: $location->recorded_at->toIso8601String(),
            ));

            return $location;
        });
    }

    public function advanceAssignment(DriverAssignment $assignment, DriverAssignmentStatus $to, int $userId): DriverAssignment
    {
        return DB::transaction(function () use ($assignment, $to, $userId): DriverAssignment {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->is_active && $locked->driver()->where('user_id', $userId)->exists(), 403);
            $allowed = match ($locked->status) {
                DriverAssignmentStatus::Assigned => [DriverAssignmentStatus::EnRoute, DriverAssignmentStatus::Rejected],
                DriverAssignmentStatus::EnRoute => [DriverAssignmentStatus::Arrived],
                default => [],
            };
            abort_unless(in_array($to, $allowed, true), 409);
            if ($to === DriverAssignmentStatus::Rejected) {
                $locked->update(['status' => $to, 'is_active' => null, 'cancelled_at' => now(), 'cancelled_by_role' => 'driver', 'cancel_reason' => 'driver_rejected', 'driver_compensable' => false]);
                Event::dispatch(new DriverAssignmentCancelled($locked->id, $locked->order_id, $locked->leg->value, 'driver_rejected', false));

                return $locked->refresh();
            }
            $locked->update([$to === DriverAssignmentStatus::EnRoute ? 'started_at' : 'arrived_at' => now(), 'status' => $to]);

            return $locked->refresh();
        });
    }

    public function rejectOffer(DriverJobOffer $offer, int $userId): DriverJobOffer
    {
        abort_unless($offer->driver()->where('user_id', $userId)->exists(), 403);
        abort_unless($offer->status === DriverJobOfferStatus::Sent && $offer->expires_at->isFuture(), 409);
        $offer->update(['status' => DriverJobOfferStatus::Rejected, 'responded_at' => now()]);
        $this->dispatch->dispatch($offer->order, $offer->leg);

        return $offer->refresh();
    }

    public function collectCashAndVerifyPickup(DriverAssignment $assignment, int $userId, string $code): OrderPickup
    {
        $pickup = DB::transaction(function () use ($assignment, $userId, $code): ?OrderPickup {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->leg->value === 'pickup' && $locked->is_active && $locked->driver()->where('user_id', $userId)->exists(), 403);
            abort_unless($locked->status === DriverAssignmentStatus::Arrived, 409);
            $order = Order::query()->lockForUpdate()->findOrFail($locked->order_id);
            $pickup = OrderPickup::query()->firstOrCreate(['order_id' => $order->id], ['driver_assignment_id' => $locked->id]);
            if ($pickup->cash_collected_at !== null) {
                return $pickup;
            }
            if ($pickup->code_locked_until?->isFuture()) {
                return null;
            }
            if ($order->pickup_code === null || ! hash_equals((string) $order->pickup_code, $code)) {
                $pickup->increment('code_attempts');
                if ($pickup->code_attempts >= 5) {
                    $pickup->update(['code_locked_until' => now()->addMinutes(10)]);
                }

                return null;
            }
            $pickup->update(['driver_assignment_id' => $locked->id, 'received_at' => now(), 'cash_collected_amount' => $order->cash_amount_due, 'cash_collected_at' => now(), 'cash_collected_by' => $userId]);
            $this->stateMachine->transition($order->id, OrderStatus::PickupInTransit, new Actor(ActorRole::Driver, $userId), 'Pickup confirmed');

            return $pickup->refresh();
        });
        if ($pickup === null) {
            throw ValidationException::withMessages(['code' => 'Pickup code is invalid or temporarily locked.']);
        }

        return $pickup;
    }

    public function handPickupToLaundry(DriverAssignment $assignment, int $userId, array $actuals): OrderPickup
    {
        return DB::transaction(function () use ($assignment, $userId, $actuals): OrderPickup {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->leg->value === 'pickup' && $locked->is_active && $locked->driver()->where('user_id', $userId)->exists(), 403);
            abort_unless($locked->status === DriverAssignmentStatus::Arrived, 409);
            $pickup = OrderPickup::query()->where('order_id', $locked->order_id)->lockForUpdate()->firstOrFail();
            if ($pickup->handed_to_laundry_at !== null) {
                return $pickup;
            }
            abort_unless($pickup->cash_collected_at !== null, 409);
            $pickup->update($actuals + ['driver_assignment_id' => $locked->id, 'handed_to_laundry_at' => now()]);

            return $pickup->refresh();
        });
    }

    public function confirmLaundryReceipt(DriverAssignment $assignment, int $staffId): OrderPickup
    {
        return DB::transaction(function () use ($assignment, $staffId): OrderPickup {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->leg->value === 'pickup', 409);
            $pickup = OrderPickup::query()->where('order_id', $locked->order_id)->lockForUpdate()->firstOrFail();
            if ($pickup->laundry_received_at !== null) {
                return $pickup;
            }
            abort_unless($pickup->handed_to_laundry_at !== null && $pickup->cash_collected_at !== null, 409);
            $pickup->update(['laundry_received_at' => now(), 'laundry_received_by' => $staffId, 'cash_handed_to_laundry_at' => now(), 'cash_handed_to_laundry_by' => $staffId]);
            if ($locked->status !== DriverAssignmentStatus::Completed) {
                $locked->update(['status' => DriverAssignmentStatus::Completed, 'completed_at' => now(), 'trip_fee_paid_at' => now()]);
                Event::dispatch(new DriverLegCompleted($locked->id, $locked->order_id, $locked->driver_id, $locked->leg->value, $this->earnings->calculate($locked)));
            }
            $this->stateMachine->transition($locked->order_id, OrderStatus::PickedUp, new Actor(ActorRole::LaundryStaff, $staffId), 'Laundry confirmed receipt');
            $locked->update(['is_active' => null]);

            return $pickup->refresh();
        });
    }

    public function deliver(DriverAssignment $assignment, int $userId, string $code, ?string $signature): OrderDelivery
    {
        $existingDelivery = OrderDelivery::query()->where('order_id', $assignment->order_id)->where('driver_assignment_id', $assignment->id)->first();
        if ($existingDelivery !== null && $assignment->driver()->where('user_id', $userId)->exists()) {
            return $existingDelivery;
        }

        $delivery = DB::transaction(function () use ($assignment, $userId, $code, $signature): ?OrderDelivery {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->leg->value === 'delivery' && $locked->is_active && $locked->driver()->where('user_id', $userId)->exists(), 403);
            abort_unless($locked->status === DriverAssignmentStatus::Arrived, 409);
            $order = Order::query()->lockForUpdate()->findOrFail($locked->order_id);
            $delivery = OrderDelivery::query()->firstOrCreate(['order_id' => $order->id], ['driver_assignment_id' => $locked->id]);
            if ($delivery->code_locked_until?->isFuture()) {
                return null;
            }
            if (($order->delivery_code === null || ! hash_equals((string) $order->delivery_code, $code)) && $signature === null) {
                $delivery->increment('code_attempts');
                if ($delivery->code_attempts >= 5) {
                    $delivery->update(['code_locked_until' => now()->addMinutes(10)]);
                }

                return null;
            }
            $delivery->update(['driver_assignment_id' => $locked->id, 'delivered_at' => now(), 'verified_at' => now(), 'signature_url' => $signature]);
            $locked->update(['status' => DriverAssignmentStatus::Completed, 'completed_at' => now()]);
            Event::dispatch(new DriverLegCompleted($locked->id, $locked->order_id, $locked->driver_id, $locked->leg->value, $this->earnings->calculate($locked)));
            $this->stateMachine->transition($order->id, OrderStatus::Delivered, new Actor(ActorRole::Driver, $userId), 'Delivery verified');
            $locked->update(['is_active' => null]);

            return $delivery->refresh();
        });
        if ($delivery === null) {
            throw ValidationException::withMessages(['code' => 'Delivery code is invalid or temporarily locked.']);
        }

        return $delivery;
    }

    public function confirmTripFeePaid(DriverAssignment $assignment, int $staffId): DriverAssignment
    {
        $assignment->refresh();
        abort_unless($assignment->status === DriverAssignmentStatus::Completed, 409);
        $laundry = $assignment->order->laundry;
        $isOwner = $laundry->owner_id === $staffId;
        $staff = $laundry->staff()->where('user_id', $staffId)->first();
        abort_unless($isOwner || ($staff !== null && ($staff->permissions === null || in_array('orders.manage', $staff->permissions, true))), 403);
        $assignment->update(['trip_fee_paid_at' => $assignment->trip_fee_paid_at ?? now()]);

        return $assignment->refresh();
    }

    public function confirmTripFeeReceived(DriverAssignment $assignment, int $userId): DriverAssignment
    {
        $assignment->refresh();
        abort_unless($assignment->driver()->where('user_id', $userId)->exists(), 403);
        abort_unless($assignment->trip_fee_paid_at !== null, 409);
        $assignment->update(['trip_fee_confirmed_at' => $assignment->trip_fee_confirmed_at ?? now()]);

        return $assignment->refresh();
    }
}
