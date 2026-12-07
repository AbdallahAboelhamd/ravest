<?php

namespace Tests\Feature\Billing;

use App\Contracts\OrderStateMachine;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Actor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Models\WalletTransaction;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Events\OrderCompleted;
use Modules\Orders\Models\Order;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * End-to-end settlement: delivering an order must create the settlement row
 * and credit the platform wallet through the real OrderCompleted listener,
 * with no Event::fake in the way.
 *
 * Uses DatabaseMigrations instead of RefreshDatabase because OrderCompleted
 * implements ShouldDispatchAfterCommit: inside RefreshDatabase's wrapping
 * transaction the after-commit callback is dropped on rollback, so the event
 * would never reach the listener.
 */
class SettlementIntegrationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_delivering_an_order_settles_it_and_credits_the_platform_wallet(): void
    {
        $driverUser = User::factory()->create(['status' => 'active']);
        $driverUser->assignRole(Role::findOrCreate(UserRole::Driver->value, 'web'));

        $order = Order::factory()->create([
            'status' => OrderStatus::OutForDelivery,
            'platform_fee' => '6.00',
            'items_subtotal' => '40.00',
            'cash_amount_due' => '52.00',
        ]);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverAssignment::factory()->create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'leg' => 'delivery',
            'is_active' => 1,
            'trip_fee_snapshot' => '9.50',
        ]);

        app(OrderStateMachine::class)->transition(
            $order->id,
            OrderStatus::Delivered,
            Actor::driver($driverUser->id),
        );

        $settlement = OrderSettlement::query()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame('settled', $settlement->status);
        // No paid online charge, so the fee falls back to the order snapshot.
        $this->assertSame(6.0, (float) $settlement->platform_fee_collected);
        $this->assertSame(52.0, (float) $settlement->cash_amount_due);
        $this->assertSame(9.5, (float) $settlement->delivery_trip_fee_paid);

        $platform = Wallet::query()
            ->where('owner_type', 'platform')
            ->where('owner_id', 0)
            ->firstOrFail();

        // payout.hold_hours defaults to 0, so the credit is immediately usable.
        $this->assertSame(6.0, (float) $platform->available_balance);
        $this->assertSame(0.0, (float) $platform->pending_balance);

        $entry = WalletTransaction::query()
            ->where('wallet_id', $platform->id)
            ->where('reference_type', 'order')
            ->where('reference_id', $order->id)
            ->where('reason', WalletTransactionReason::Settlement->value)
            ->firstOrFail();

        $this->assertSame(6.0, (float) $entry->amount);
        $this->assertSame(6.0, (float) $entry->balance_after);
    }

    public function test_delivering_the_same_order_twice_does_not_double_credit_the_wallet(): void
    {
        $driverUser = User::factory()->create(['status' => 'active']);
        $driverUser->assignRole(Role::findOrCreate(UserRole::Driver->value, 'web'));

        $order = Order::factory()->create([
            'status' => OrderStatus::OutForDelivery,
            'platform_fee' => '4.00',
        ]);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverAssignment::factory()->create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'leg' => 'delivery',
            'is_active' => 1,
        ]);

        $machine = app(OrderStateMachine::class);
        $actor = Actor::driver($driverUser->id);
        $machine->transition($order->id, OrderStatus::Delivered, $actor);

        // Re-dispatch the completion event to prove settlement is idempotent.
        event(new OrderCompleted($order->id));

        $this->assertSame(1, OrderSettlement::query()->where('order_id', $order->id)->count());
        $platform = Wallet::query()->where('owner_type', 'platform')->where('owner_id', 0)->firstOrFail();
        $this->assertSame(4.0, (float) $platform->available_balance);
    }
}
