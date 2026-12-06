<?php

namespace Tests\Feature\Logistics;

use App\Enums\AssignmentLeg;
use App\Enums\UserRole;
use App\Support\DistanceProvider;
use App\Support\DistanceResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\Laundry;
use Modules\Logistics\Enums\DriverDocumentType;
use Modules\Logistics\Events\DriverJobOffered;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverDocument;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Services\DispatchService;
use Modules\Orders\Models\Order;
use Spatie\Permission\Models\Role;
use Tests\Feature\Orders\OrderTestCase;

class DispatchTest extends OrderTestCase
{
    public function test_dispatch_broadcasts_to_all_eligible_drivers_once_per_order_leg(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.5100000', '41.5100000');
        $laundry = Laundry::factory()->create(['lat' => '27.5200000', 'lng' => '41.5200000']);
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => 'awaiting_pickup_driver',
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'pickup_address_snapshot' => ['lat' => '27.5000000', 'lng' => '41.5000000'],
            'delivery_address_snapshot' => ['lat' => '27.5100000', 'lng' => '41.5100000'],
        ]);
        // Broadcast reaches every eligible driver regardless of distance —
        // the far driver still gets an offer.
        $nearDriver = $this->availableDriver('27.5010000', '41.5010000');
        $farDriver = $this->availableDriver('30.0000000', '50.0000000');
        // Ineligible drivers get nothing: offline, missing documents, busy.
        Driver::factory()->create(['status' => 'approved', 'availability' => 'offline']);
        $noDocs = Driver::factory()->create(['status' => 'approved', 'availability' => 'online']);
        $busy = $this->availableDriver('27.5030000', '41.5030000');
        DriverJobOffer::factory()->create(['order_id' => $order->id, 'leg' => 'pickup', 'driver_id' => $busy->id, 'status' => 'sent']);
        Event::fake([DriverJobOffered::class]);

        $dispatch = app(DispatchService::class);
        $firstOffers = $dispatch->dispatch($order, AssignmentLeg::Pickup);
        $secondOffers = $dispatch->dispatch($order->fresh(), AssignmentLeg::Pickup);

        $this->assertCount(2, $firstOffers);
        $this->assertEqualsCanonicalizing([$nearDriver->id, $farDriver->id], $firstOffers->pluck('driver_id')->all());
        $this->assertCount(0, $secondOffers);
        $this->assertDatabaseCount('driver_job_offers', 3);
        Event::assertDispatched(DriverJobOffered::class, 2);
    }

    public function test_accepting_offer_snapshots_zone_fee_and_reassign_reuses_it(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.5100000', '41.5100000');
        $laundry = Laundry::factory()->create(['lat' => '27.5200000', 'lng' => '41.5200000']);
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => 'awaiting_pickup_driver',
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'pickup_address_snapshot' => ['lat' => '27.5000000', 'lng' => '41.5000000'],
            'delivery_address_snapshot' => ['lat' => '27.5100000', 'lng' => '41.5100000'],
            'pickup_fee' => '8.00',
            'delivery_fee' => '12.50',
        ]);
        $driver = $this->availableDriver('27.5010000', '41.5010000');
        $distanceProvider = \Mockery::mock(DistanceProvider::class);
        $distanceProvider->shouldReceive('distance')->once()->andReturn(new DistanceResult('2.97', 'haversine_fallback'));
        app()->instance(DistanceProvider::class, $distanceProvider);
        $offer = app(DispatchService::class)->dispatch($order, AssignmentLeg::Pickup)->firstOrFail();
        $driver->user->assignRole(Role::findOrCreate(UserRole::Driver->value, 'web'));
        $assignment = app(DispatchService::class)->accept($offer->id, $driver->user_id);
        $distance = $assignment->distance_km;
        $replacement = $this->availableDriver('27.5020000', '41.5020000');
        $admin = $this->userWithRole(UserRole::Admin);

        $reassigned = app(DispatchService::class)->reassign($assignment, $replacement, $admin->id);

        $this->assertSame('8.00', $assignment->trip_fee_snapshot);
        $this->assertSame('8.00', $reassigned->trip_fee_snapshot);
        $this->assertSame($distance, $reassigned->distance_km);
        $this->assertNull($assignment->fresh()->is_active);
        $this->assertTrue($reassigned->fresh()->is_active);
        $this->assertDatabaseCount('driver_assignments', 2);
    }

    public function test_driver_cannot_accept_another_drivers_offer(): void
    {
        $order = Order::factory()->create();
        $owner = $this->userWithRole(UserRole::Driver);
        $otherDriver = $this->userWithRole(UserRole::Driver);
        $ownerProfile = Driver::factory()->create(['user_id' => $owner->id]);
        Driver::factory()->create(['user_id' => $otherDriver->id]);
        $offer = DriverJobOffer::factory()->create(['order_id' => $order->id, 'driver_id' => $ownerProfile->id]);

        $this->actingAs($otherDriver)->postJson('/api/v1/driver/jobs/'.$offer->id.'/accept')->assertForbidden();
        $this->assertDatabaseCount('driver_assignments', 0);
    }

    public function test_expiry_sweep_marks_offers_expired_and_redispatch_revives_them(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.5100000', '41.5100000');
        $laundry = Laundry::factory()->create(['lat' => '27.5200000', 'lng' => '41.5200000']);
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'pickup_address_snapshot' => ['lat' => '27.5000000', 'lng' => '41.5000000'],
            'delivery_address_snapshot' => ['lat' => '27.5100000', 'lng' => '41.5100000'],
        ]);
        $firstDriver = $this->availableDriver('27.5010000', '41.5010000');
        $nextDriver = $this->availableDriver('27.5020000', '41.5020000');
        $offers = app(DispatchService::class)->dispatch($order, AssignmentLeg::Pickup);
        $this->assertCount(2, $offers);
        DriverJobOffer::query()->where('order_id', $order->id)->update(['expires_at' => now()->subMinute()]);

        $this->artisan('logistics:expire-driver-job-offers')->assertSuccessful();

        // Sweep expires the stale offers, then re-dispatch revives them as
        // fresh sent offers for the same broadcast audience.
        $this->assertDatabaseCount('driver_job_offers', 2);
        $this->assertDatabaseHas('driver_job_offers', [
            'order_id' => $order->id,
            'leg' => 'pickup',
            'driver_id' => $firstDriver->id,
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('driver_job_offers', [
            'order_id' => $order->id,
            'leg' => 'pickup',
            'driver_id' => $nextDriver->id,
            'status' => 'sent',
        ]);
        $this->assertTrue(DriverJobOffer::query()->where('order_id', $order->id)->where('expires_at', '>', now())->exists());
    }

    public function test_a_second_accept_for_the_same_leg_is_rejected_as_a_conflict(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.5100000', '41.5100000');
        $laundry = Laundry::factory()->create(['lat' => '27.5200000', 'lng' => '41.5200000']);
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => 'awaiting_pickup_driver',
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'pickup_address_snapshot' => ['lat' => '27.5000000', 'lng' => '41.5000000'],
            'delivery_address_snapshot' => ['lat' => '27.5100000', 'lng' => '41.5100000'],
        ]);
        $firstDriver = $this->availableDriver('27.5010000', '41.5010000');
        $secondDriver = $this->availableDriver('27.5020000', '41.5020000');

        $offers = app(DispatchService::class)->dispatch($order, AssignmentLeg::Pickup);
        $this->assertCount(2, $offers);

        $firstOffer = $offers->firstWhere('driver_id', $firstDriver->id);
        $secondOffer = $offers->firstWhere('driver_id', $secondDriver->id);

        $this->actingAs($firstDriver->user)
            ->postJson("/api/v1/driver/jobs/{$firstOffer->id}/accept")
            ->assertSuccessful();

        // The second driver's offer was expired by the first accept, and the
        // leg is now taken — the API must answer 409, never a 500.
        $this->actingAs($secondDriver->user)
            ->postJson("/api/v1/driver/jobs/{$secondOffer->id}/accept")
            ->assertStatus(409);

        $this->assertDatabaseCount('driver_assignments', 1);
    }

    public function test_the_unique_index_race_is_reported_as_a_conflict(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.5100000', '41.5100000');
        $laundry = Laundry::factory()->create(['lat' => '27.5200000', 'lng' => '41.5200000']);
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => 'awaiting_pickup_driver',
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'pickup_address_snapshot' => ['lat' => '27.5000000', 'lng' => '41.5000000'],
            'delivery_address_snapshot' => ['lat' => '27.5100000', 'lng' => '41.5100000'],
        ]);
        $driver = $this->availableDriver('27.5010000', '41.5010000');
        $offer = DriverJobOffer::factory()->create([
            'order_id' => $order->id, 'leg' => 'pickup', 'driver_id' => $driver->id,
            'status' => 'sent', 'expires_at' => now()->addMinutes(5),
        ]);

        // Simulate a concurrent accept landing between the existence check and
        // the insert: a competing active assignment appears mid-transaction,
        // so the unique (order_id, leg, is_active) index — not the guard —
        // rejects this accept. Without the catch this would surface as a 500.
        $injected = false;
        DriverAssignment::creating(function () use (&$injected, $order, $driver): void {
            if ($injected) {
                return;
            }
            $injected = true;
            DB::table('driver_assignments')->insert([
                'order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => 'pickup',
                'status' => 'assigned', 'is_active' => 1, 'assigned_by' => 'auto',
                'trip_fee_snapshot' => '0.00', 'assigned_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->actingAs($driver->user)
            ->postJson("/api/v1/driver/jobs/{$offer->id}/accept")
            ->assertStatus(409);

        // The whole transaction rolled back — including the injected row.
        $this->assertDatabaseCount('driver_assignments', 0);
    }

    private function availableDriver(string $lat, string $lng): Driver
    {
        $driver = Driver::factory()->create(['status' => 'approved', 'availability' => 'online', 'last_lat' => $lat, 'last_lng' => $lng]);
        foreach (DriverDocumentType::cases() as $type) {
            DriverDocument::factory()->create(['driver_id' => $driver->id, 'type' => $type, 'status' => 'approved', 'expires_at' => now()->addMonth()]);
        }

        return $driver;
    }
}
