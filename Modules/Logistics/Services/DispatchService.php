<?php

namespace Modules\Logistics\Services;

use App\Enums\AssignmentLeg;
use App\Support\DistanceProvider;
use App\Support\DistanceResult;
use App\Support\LatLng;
use App\Support\Settings;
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
        [$lat, $lng] = $this->target($order, $leg);
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return collect();
        }
        if (! $this->hasDistanceCoordinates($order, $leg)) {
            return collect();
        }
        $limit = max(1, Settings::int('driver.dispatch_candidates', 5));
        $radius = max(1.0, (float) Settings::get('driver.dispatch_radius_km', '30'));
        $latDelta = $radius / 111;
        $lngDelta = $radius / max(1.0, 111 * abs(cos(deg2rad((float) $lat))));
        $query = Driver::query()->where('status', 'approved')->where('availability', 'online')
            ->whereDoesntHave('assignments', fn ($query) => $query->where('is_active', 1))
            ->whereDoesntHave('jobOffers', fn ($offers) => $offers->where('order_id', $order->id)->where('leg', $leg->value))
            ->whereBetween('last_lat', [(float) $lat - $latDelta, (float) $lat + $latDelta])
            ->whereBetween('last_lng', [(float) $lng - $lngDelta, (float) $lng + $lngDelta]);
        foreach (DriverDocumentType::cases() as $type) {
            $query->whereHas('documents', fn ($documents) => $documents->where('type', $type->value)->where('status', 'approved')->where(function ($valid): void {
                $valid->whereNull('expires_at')->orWhere('expires_at', '>', now());
            }));
        }
        $drivers = $query->whereNotNull('last_lat')->whereNotNull('last_lng')->get()
            ->sortBy(fn (Driver $driver): float => $this->haversine((float) $lat, (float) $lng, (float) $driver->last_lat, (float) $driver->last_lng))
            ->take($limit);

        return DB::transaction(function () use ($order, $leg, $drivers): Collection {
            $offers = collect();
            foreach ($drivers as $driver) {
                $offer = DriverJobOffer::query()->firstOrCreate(
                    ['order_id' => $order->id, 'leg' => $leg->value, 'driver_id' => $driver->id],
                    ['status' => DriverJobOfferStatus::Sent, 'sent_at' => now(), 'expires_at' => now()->addMinutes(max(1, Settings::int('driver.offer_expiry_minutes', 5)))]
                );
                if ($offer->wasRecentlyCreated) {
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
            abort_unless(! DriverAssignment::query()->where('order_id', $offer->order_id)->where('leg', $offer->leg->value)->where('is_active', 1)->exists(), 409);
            $driver = $offer->driver;
            abort_unless($driver->status->value === 'approved' && $driver->availability === 'online' && ! $driver->assignments()->where('is_active', 1)->exists() && $this->hasValidDocuments($driver), 409);

            $assignment = $this->createAssignment($order, $driver, $offer->leg, AssignedBy::Auto, null, $offer);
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

        return DriverAssignment::query()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => $leg, 'status' => DriverAssignmentStatus::Assigned,
            'is_active' => 1, 'assigned_by' => $by, 'assigned_by_user_id' => $adminId, 'offer_id' => $offer?->id,
            'assigned_at' => now(), 'trip_fee_snapshot' => Settings::money('driver.trip_fee', '5.00')->toString(),
            'distance_km' => $distance?->km, 'distance_source' => $distance?->source,
        ]);
    }

    private function distanceFor(Order $order, AssignmentLeg $leg): DistanceResult
    {
        $laundry = Laundry::query()->find($order->laundry_id);
        $pickup = $order->pickup_address_snapshot;
        $delivery = $order->delivery_address_snapshot;
        abort_unless($this->hasDistanceCoordinates($order, $leg), 409, 'Dispatch coordinates are incomplete.');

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

    /** @return array{string, string} */
    private function target(Order $order, AssignmentLeg $leg): array
    {
        if ($leg === AssignmentLeg::Pickup) {
            $address = $order->pickup_address_snapshot;

            return [is_array($address) ? (string) ($address['lat'] ?? '') : '', is_array($address) ? (string) ($address['lng'] ?? '') : ''];
        }
        $laundry = Laundry::query()->find($order->laundry_id);

        return [$laundry?->lat === null ? '' : (string) $laundry->lat, $laundry?->lng === null ? '' : (string) $laundry->lng];
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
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
