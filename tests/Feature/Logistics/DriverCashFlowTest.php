<?php

namespace Tests\Feature\Logistics;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\OrderPickup;
use Modules\Logistics\Services\CashDriverEarningsCalculator;
use Modules\Logistics\Services\DriverOperationsService;
use Modules\Orders\Events\OrderCompleted;
use Modules\Orders\Models\Order;
use Tests\Feature\Orders\OrderTestCase;

class DriverCashFlowTest extends OrderTestCase
{
    public function test_driver_earnings_are_the_flat_trip_fee_snapshot(): void
    {
        $assignment = DriverAssignment::factory()->create(['trip_fee_snapshot' => '7.25', 'weight_kg' => '30.000', 'distance_km' => '100.00']);

        $this->assertTrue(app(CashDriverEarningsCalculator::class)->calculate($assignment)->equals(Money::of('7.25')));
    }

    public function test_pickup_verification_collects_exact_cash_due_and_transitions_through_state_machine(): void
    {
        [$user, $order, $assignment] = $this->pickupAssignment();

        $pickup = app(DriverOperationsService::class)->collectCashAndVerifyPickup($assignment, $user->id, '123456');

        $this->assertSame('57.50', $pickup->cash_collected_amount);
        $this->assertSame($user->id, $pickup->cash_collected_by);
        $this->assertNotNull($pickup->cash_collected_at);
        $this->assertSame(OrderStatus::PickupInTransit, $order->fresh()->status);
    }

    public function test_failed_pickup_codes_persist_attempts_and_apply_lockout(): void
    {
        [$user, $order, $assignment] = $this->pickupAssignment();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                app(DriverOperationsService::class)->collectCashAndVerifyPickup($assignment, $user->id, '000000');
                $this->fail('Expected invalid code to fail.');
            } catch (ValidationException) {
                $this->assertSame(OrderStatus::AwaitingPickupDriver, $order->fresh()->status);
            }
        }

        $pickup = OrderPickup::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(5, $pickup->code_attempts);
        $this->assertTrue($pickup->code_locked_until->isFuture());
    }

    public function test_driver_location_requires_active_assignment_and_is_throttled(): void
    {
        [$user] = $this->pickupAssignment();
        $operations = app(DriverOperationsService::class);
        $location = $operations->ping($user->id, '27.5000000', '41.5000000');

        $this->assertSame('27.5000000', $location->lat);
        $this->expectException(ValidationException::class);
        $operations->ping($user->id, '27.5000001', '41.5000001');
    }

    public function test_pickup_cash_is_handed_to_laundry_and_trip_fee_is_confirmed_by_both_parties(): void
    {
        [$driverUser, $order, $assignment] = $this->pickupAssignment();
        $operations = app(DriverOperationsService::class);
        $operations->collectCashAndVerifyPickup($assignment, $driverUser->id, '123456');
        $operations->handPickupToLaundry($assignment, $driverUser->id, ['pieces_count' => 3, 'weight_kg' => '1.250']);
        $laundryStaffUser = $this->userWithRole(UserRole::LaundryStaff);
        LaundryStaff::factory()->create(['laundry_id' => $order->laundry_id, 'user_id' => $laundryStaffUser->id, 'permissions' => ['orders.manage']]);

        $pickup = $operations->confirmLaundryReceipt($assignment, $laundryStaffUser->id);
        $paid = $operations->confirmTripFeePaid($assignment->fresh(), $laundryStaffUser->id);
        $confirmed = $operations->confirmTripFeeReceived($paid, $driverUser->id);

        $this->assertNotNull($pickup->cash_handed_to_laundry_at);
        $this->assertNotNull($pickup->laundry_received_at);
        $this->assertSame(OrderStatus::PickedUp, $order->fresh()->status);
        $this->assertNotNull($confirmed->trip_fee_paid_at);
        $this->assertNotNull($confirmed->trip_fee_confirmed_at);
        $this->assertNull($confirmed->is_active);
    }

    public function test_delivery_requires_code_and_laundry_and_driver_confirm_trip_fee_separately(): void
    {
        $driverUser = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        $order = Order::factory()->create(['status' => OrderStatus::OutForDelivery]);
        $order->delivery_code = '654321';
        $order->save();
        $assignment = DriverAssignment::factory()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => 'delivery', 'status' => 'arrived', 'is_active' => 1,
        ]);
        $laundryStaffUser = $this->userWithRole(UserRole::LaundryStaff);
        LaundryStaff::factory()->create(['laundry_id' => $order->laundry_id, 'user_id' => $laundryStaffUser->id, 'permissions' => ['orders.manage']]);
        Event::fake([OrderCompleted::class]);

        $delivery = app(DriverOperationsService::class)->deliver($assignment, $driverUser->id, '654321', null);
        $paid = app(DriverOperationsService::class)->confirmTripFeePaid($assignment->fresh(), $laundryStaffUser->id);

        $this->assertNotNull($delivery->verified_at);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertNotNull($paid->trip_fee_paid_at);
        $this->assertNull($paid->trip_fee_confirmed_at);
        Event::assertDispatched(OrderCompleted::class);
    }

    public function test_driver_cannot_go_online_without_all_valid_documents(): void
    {
        $driverUser = $this->userWithRole(UserRole::Driver);
        Driver::factory()->create(['user_id' => $driverUser->id, 'status' => 'approved']);
        $this->expectException(ValidationException::class);

        app(DriverOperationsService::class)->setAvailability($driverUser->id, 'online');
    }

    /** @return array{User, Order, DriverAssignment} */
    private function pickupAssignment(): array
    {
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id]);
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingPickupDriver, 'cash_amount_due' => '57.50']);
        $order->pickup_code = '123456';
        $order->save();
        $assignment = DriverAssignment::factory()->create([
            'order_id' => $order->id, 'driver_id' => $driver->id, 'leg' => 'pickup', 'status' => 'arrived', 'is_active' => 1,
        ]);

        return [$user, $order, $assignment];
    }
}
