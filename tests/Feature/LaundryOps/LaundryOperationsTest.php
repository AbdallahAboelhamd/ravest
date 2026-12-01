<?php

namespace Tests\Feature\LaundryOps;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;
use Modules\LaundryOps\Events\PriceAdjustmentDecided;
use Modules\LaundryOps\Events\PriceAdjustmentRequested;
use Modules\LaundryOps\Services\LaundryOperationsService;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Enums\PriceAdjustmentStatus;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderItem;
use Tests\Feature\Orders\OrderTestCase;

class LaundryOperationsTest extends OrderTestCase
{
    public function test_laundry_acceptance_transitions_order_and_starts_pickup_dispatch(): void
    {
        [$staff, $laundry] = $this->laundryStaff();
        $order = Order::factory()->create(['laundry_id' => $laundry->id, 'status' => OrderStatus::AwaitingLaundryAccept]);

        $result = app(LaundryOperationsService::class)->accept($order->id, $staff->id);

        $this->assertSame(OrderStatus::AwaitingPickupDriver, $result->status);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_status' => 'laundry_accepted']);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_status' => 'awaiting_pickup_driver']);
    }

    public function test_laundry_cycle_requires_sequential_stages_and_moves_order_via_state_machine(): void
    {
        [$staff, $laundry] = $this->laundryStaff();
        $order = Order::factory()->create(['laundry_id' => $laundry->id, 'status' => OrderStatus::PickedUp]);
        $operations = app(LaundryOperationsService::class);

        $operations->advanceCycle($order->id, $staff->id, LaundryCycleStage::Received);
        $operations->advanceCycle($order->id, $staff->id, LaundryCycleStage::Inspecting);
        $operations->advanceCycle($order->id, $staff->id, LaundryCycleStage::Washing);

        $this->assertSame(OrderStatus::Washing, $order->fresh()->status);
        $this->assertDatabaseCount('laundry_cycles', 3);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_status' => 'washing']);
    }

    public function test_price_adjustment_records_catalog_actuals_and_settles_without_online_payment(): void
    {
        [$staff, $laundry] = $this->laundryStaff();
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => OrderStatus::PickedUp,
            'estimated_total' => '10.00',
            'cash_amount_due' => '10.00',
        ]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'unit' => 'kg', 'quantity' => '1.000', 'unit_price' => '10.00']);
        Event::fake([PriceAdjustmentRequested::class, PriceAdjustmentDecided::class]);

        $adjustment = app(LaundryOperationsService::class)->requestPriceAdjustment(
            $order->id,
            $staff->id,
            [['order_item_id' => $item->id, 'actual_weight_kg' => '2.000']],
            'Actual weight after inspection',
        );

        $this->assertSame(PriceAdjustmentStatus::PendingCustomer, $adjustment->status);
        $this->assertSame('2.000', $item->fresh()->actual_weight_kg);
        $this->assertSame('10.00', $order->fresh()->estimated_total);
        $this->assertDatabaseHas('order_price_adjustments', ['order_id' => $order->id, 'status' => 'pending_customer']);
        $this->assertDatabaseCount('payments', 0);
        Event::assertDispatched(PriceAdjustmentRequested::class);
    }

    public function test_laundry_staff_cannot_operate_on_another_laundrys_order(): void
    {
        [$staff, $laundry] = $this->laundryStaff();
        $otherLaundry = Laundry::factory()->create();
        $order = Order::factory()->create(['laundry_id' => $otherLaundry->id, 'status' => OrderStatus::PickedUp]);

        $this->actingAs($staff)->postJson('/api/v1/laundry/orders/'.$order->id.'/cycle', ['stage' => 'received'])->assertForbidden();
    }

    public function test_approved_cash_adjustment_updates_reporting_totals_without_billing_rows(): void
    {
        [$staff, $laundry] = $this->laundryStaff();
        $order = Order::factory()->create([
            'laundry_id' => $laundry->id,
            'status' => OrderStatus::PickedUp,
            'estimated_total' => '10.00',
            'cash_amount_due' => '10.00',
        ]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'unit' => 'kg', 'quantity' => '1.000', 'unit_price' => '10.00']);
        $operations = app(LaundryOperationsService::class);
        $adjustment = $operations->requestPriceAdjustment($order->id, $staff->id, [['order_item_id' => $item->id, 'actual_weight_kg' => '2.000']], 'Actual weight after inspection');

        $operations->decidePriceAdjustment($adjustment->id, $order->customer_id, true);

        $this->assertSame($adjustment->new_total, $order->fresh()->final_total);
        $this->assertSame($adjustment->new_total, $order->fresh()->total);
        $this->assertDatabaseCount('payments', 0);
    }

    private function laundryStaff(): array
    {
        $user = $this->userWithRole(UserRole::LaundryStaff);
        $laundry = Laundry::factory()->create();
        LaundryStaff::factory()->create(['user_id' => $user->id, 'laundry_id' => $laundry->id, 'permissions' => ['orders.manage']]);

        return [$user, $laundry];
    }
}
