<?php

namespace Tests\Feature\Logistics;

use App\Enums\AssignmentLeg;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Support\DistanceProvider;
use App\Support\DistanceResult;
use App\Support\Settings;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\Laundry;
use Modules\Logistics\Enums\DriverDocumentType;
use Modules\Logistics\Events\DriverJobOffered;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Services\DispatchService;
use Modules\Orders\Models\Order;
use Spatie\Permission\Models\Role;
use Tests\Feature\Orders\OrderTestCase;

class DispatchTest extends OrderTestCase
{
    public function test_dispatch_offers_to_nearest_available_drivers_once_per_order_leg(): void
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
        Event::fake([DriverJobOffered::class]);

        $dispatch = app(DispatchService::class);
        $firstOffers = $dispatch->dispatch($order, AssignmentLeg::Pickup);
        $secondOffers = $dispatch->dispatch($order->fresh(), AssignmentLeg::Pickup);

        $this->assertCount(1, $firstOffers);
        $this->assertSame($driver->id, $firstOffers->first()->driver_id);
        $this->assertCount(0, $secondOffers);
        $this->assertDatabaseCount('driver_job_offers', 1);
        Event::assertDispatched(DriverJobOffered::class);
    }

    public function test_accepting_offer_assigns_flat_trip_fee_and_reassign_reuses_distance(): void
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

        $this->assertSame('5.00', $reassigned->trip_fee_snapshot);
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

    public function test_expiry_sweep_marks_offer_expired_and_dispatches_to_next_driver(): void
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
        Setting::query()->create(['key' => 'driver.dispatch_candidates', 'value' => 1, 'type' => 'number', 'group' => 'logistics']);
        Settings::flush();
        $offer = app(DispatchService::class)->dispatch($order, AssignmentLeg::Pickup)->firstOrFail();
        $offer->update(['expires_at' => now()->subMinute()]);

        $this->artisan('logistics:expire-driver-job-offers')->assertSuccessful();

        $this->assertDatabaseHas('driver_job_offers', ['id' => $offer->id, 'status' => 'expired']);
        $this->assertDatabaseCount('driver_job_offers', 2);
        $this->assertDatabaseHas('driver_job_offers', [
            'order_id' => $order->id,
            'leg' => 'pickup',
            'driver_id' => $firstDriver->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('driver_job_offers', [
            'order_id' => $order->id,
            'leg' => 'pickup',
            'driver_id' => $nextDriver->id,
            'status' => 'sent',
        ]);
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
