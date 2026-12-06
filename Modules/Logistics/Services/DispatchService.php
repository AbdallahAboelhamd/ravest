<?php

namespace Modules\Logistics\Services;

use App\Enums\AssignmentLeg;
use App\Support\DistanceProvider;
use App\Support\DistanceResult;
use App\Support\LatLng;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\Laundry;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Enums\DriverDocumentType;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Logistics\Events\DriverAssigned;
use Modules\Logistics\Events\DriverAssignmentCancelled;
use Modules\Logistics\Events\DriverJobOffered;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Orders\Enums\AssignedBy;
use Modules\Orders\Models\Order;

class DispatchService
{
    public function __construct(private readonly DistanceProvider $distanceProvider) {}

    public function dispatch(Order $order, AssignmentLeg $leg): Collection
    {
        // Broadcast model: every eligible driver sees the job — first accept wins.
        // Distance is informational only; missing coordinates do not block offers.
        $query = Driver::query()->where('status', 'approved')->where('availability', 'online')
            ->whereDoesntHave('assignments', fn ($query) => $query->where('is_active', 1))
            ->whereDoesntHave('jobOffers', fn ($offers) => $offers->where('order_id', $order->id)->where('leg', $leg->value)->whereIn('status', [DriverJobOfferStatus::Sent->value, DriverJobOfferStatus::Accepted->value, DriverJobOfferStatus::Rejected->value]));
        foreach (DriverDocumentType::cases() as $type) {
            $query->whereHas('documents', fn ($documents) => $documents->where('type', $type->value)->where('status', 'approved')->where(function ($valid): void {
                $valid->whereNull('expires_at')->orWhere('expires_at', '>', now());
            }));
        }
        $drivers = $query->get();

        return DB::transaction(function () use ($order, $leg, $drivers): Collection {
            $offers = collect();
            foreach ($drivers as $driver) {
                $offer = DriverJobOffer::query()->firstOrCreate(
                    ['order_id' => $order->id, 'leg' => $leg->value, 'driver_id' => $driver->id],
                    ['status' => DriverJobOfferStatus::Sent, 'sent_at' => now(), 'expires_at' => now()->addMinutes(max(1, Settings::int('driver.offer_expiry_minutes', 5)))]
                );
                // A previously expired offer is revived as a fresh sent offer
                // so re-dispatch reaches every eligible driver. Rejected
                // drivers are excluded above and never revived.
                if (! $offer->wasRecentlyCreated && $offer->status === DriverJobOfferStatus::Expired) {
                    $offer->update(['status' => DriverJobOfferStatus::Sent, 'sent_at' => now(), 'expires_at' => now()->addMinutes(max(1, Settings::int('driver.offer_expiry_minutes', 5))), 'responded_at' => null]);
                }
                if ($offer->wasRecentlyCreated || $offer->wasChanged()) {
                    Event::dispatch(new DriverJobOffered($offer->id, $order->id, $driver->id, $leg->value, $offer->expires_at->toIso8601String()));
                    $offers->push($offer);
                }
            }

            return $offers;
        });
    }

    public function accept(int $offerId, int $userId): DriverAssignment
    {
        return DB::transaction(function () use ($offerId, $userId): DriverAssignment {
            $offer = DriverJobOffer::query()->lockForUpdate()->findOrFail($offerId);
            abort_unless($offer->driver()->where('user_id', $userId)->exists(), 403);
            abort_unless($offer->status === DriverJobOfferStatus::Sent && $offer->expires_at->isFuture(), 409);
            $order = Order::query()->lockForUpdate()->findOrFail($offer->order_id);
            $expectedStatus = $offer->leg === AssignmentLeg::Pickup ? 'awaiting_pickup_driver' : 'awaiting_delivery_driver';
            abort_unless($order->status->value === $expectedStatus, 409);

            // Lock assignments for this order+leg to prevent concurrent accepts
            // from triggering the unique (order_id, leg, is_active) index.
            DriverAssignment::query()->lockForUpdate()
                ->where('order_id', $offer->order_id)
                ->where('leg', $offer->leg->value)
                ->get();

            abort_unless(! DriverAssignment::query()->where('order_id', $offer->order_id)->where('leg', $offer->leg->value)->where('is_active', 1)->exists(), 409);
            $driver = $offer->driver;
            abort_unless($driver->status->value === 'approved' && $driver->availability === 'online' && ! $driver->assignments()->where('is_active', 1)->exists() && $this->hasValidDocuments($driver), 409);

            try {
                $assignment = $this->createAssignment($order, $driver, $offer->leg, AssignedBy::Auto, null, $offer);
            } catch (UniqueConstraintViolationException) {
                // Two offers for the same leg were accepted concurrently: the
                // unique (order_id, leg, is_active) index fired after both
                // transactions passed the existence check. Report a conflict
                // instead of leaking a 500.
                abort(409, 'This leg is already assigned to another driver.');
            }

            $offer->update(['status' => DriverJobOfferStatus::Accepted, 'responded_at' => now()]);
            DriverJobOffer::query()->where('order_id', $offer->order_id)->where('leg', $offer->leg->value)->where('id', '<>', $offer->id)->where('status', DriverJobOfferStatus::Sent)->update(['status' => DriverJobOfferStatus::Expired, 'responded_at' => now()]);
            Event::dispatch(new DriverAssigned($assignment->id, $assignment->order_id, $assignment->driver_id, $assignment->leg->value, $assignment->assigned_by->value));

            return $assignment;
        });
    }

    public function reassign(DriverAssignment $old, Driver $driver, int $adminUserId): DriverAssignment
    {
        return DB::transaction(function () use ($old, $driver, $adminUserId): DriverAssignment {
            $old = DriverAssignment::query()->lockForUpdate()->findOrFail($old->id);
            abort_unless($old->is_active, 409);
            $old->update(['is_active' => null, 'status' => DriverAssignmentStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by_role' => 'admin', 'cancel_reason' => 'reassigned']);
            Event::dispatch(new DriverAssignmentCancelled($old->id, $old->order_id, $old->leg->value, 'reassigned', false));
            abort_unless($driver->status->value === 'approved' && $driver->availability === 'online' && ! $driver->assignments()->where('is_active', 1)->exists() && $this->hasValidDocuments($driver), 409);
            $new = DriverAssignment::query()->create([
                'order_id' => $old->order_id, 'driver_id' => $driver->id, 'leg' => $old->leg,
                'status' => DriverAssignmentStatus::Assigned, 'is_active' => 1, 'assigned_by' => AssignedBy::Manual,
                'assigned_by_user_id' => $adminUserId, 'assigned_at' => now(), 'trip_fee_snapshot' => $old->trip_fee_snapshot,
                'distance_km' => $old->distance_km, 'distance_source' => $old->distance_source,
            ]);
            Event::dispatch(new DriverAssigned($new->id, $new->order_id, $new->driver_id, $new->leg->value, $new->assigned_by->value));

            return $new;
        });
    }

    private function createAssignment(Order $order, Driver $driver, AssignmentLeg $leg, AssignedBy $by, ?int $adminId, ?DriverJobOffer $offer): DriverAssignment
    {
        $distance = $this->distanceFor($order, $leg);

        // Driver earnings = the zone fee charged to the customer for this leg
        // (pickup_fee / delivery_fee), kept out of the cash the driver
        // collects — the laundry receives the remainder.
        $tripFee = Money::of((string) ($leg === AssignmentLeg::Pickup ? $order->pickup_fee : $order->delivery_fee));

        return DriverAssignment::query()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => $leg, 'status' => DriverAssignmentStatus::Assigned,
            'is_active' => 1, 'assigned_by' => $by, 'assigned_by_user_id' => $adminId, 'offer_id' => $offer?->id,
            'assigned_at' => now(), 'trip_fee_snapshot' => $tripFee->toString(),
            'distance_km' => $distance?->km, 'distance_source' => $distance?->source,
        ]);
    }

    private function distanceFor(Order $order, AssignmentLeg $leg): ?DistanceResult
    {
        if (! $this->hasDistanceCoordinates($order, $leg)) {
            return null;
        }
        $laundry = Laundry::query()->find($order->laundry_id);
        $pickup = $order->pickup_address_snapshot;
        $delivery = $order->delivery_address_snapshot;

        $from = $leg === AssignmentLeg::Pickup ? new LatLng((string) $pickup['lat'], (string) $pickup['lng']) : new LatLng((string) $laundry->lat, (string) $laundry->lng);
        $to = $leg === AssignmentLeg::Pickup ? new LatLng((string) $laundry->lat, (string) $laundry->lng) : new LatLng((string) $delivery['lat'], (string) $delivery['lng']);

        return $this->distanceProvider->distance($from, $to);
    }

    private function hasDistanceCoordinates(Order $order, AssignmentLeg $leg): bool
    {
        $laundry = Laundry::query()->find($order->laundry_id);
        $snapshot = $leg === AssignmentLeg::Pickup ? $order->pickup_address_snapshot : $order->delivery_address_snapshot;

        return $laundry !== null
            && is_numeric($laundry->lat)
            && is_numeric($laundry->lng)
            && is_array($snapshot)
            && is_numeric($snapshot['lat'] ?? null)
            && is_numeric($snapshot['lng'] ?? null);
    }

    private function hasValidDocuments(Driver $driver): bool
    {
        foreach (DriverDocumentType::cases() as $type) {
            if (! $driver->documents()->where('type', $type->value)->where('status', 'approved')->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })->exists()) {
                return false;
            }
        }

        return true;
    }
}
