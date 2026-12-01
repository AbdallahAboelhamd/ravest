<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Services\CatalogOrderPricingService;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderItem;
use Tests\TestCase;

class CatalogPricingActualsTest extends TestCase
{
    use RefreshDatabase;

    public function test_recorded_weight_actuals_are_scoped_and_used_for_recalculation(): void
    {
        $order = Order::factory()->create();
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'unit' => 'kg', 'quantity' => '1.000', 'unit_price' => '10.00']);
        $service = app(CatalogOrderPricingService::class);

        $service->recordActuals($order->id, [['order_item_id' => $item->id, 'actual_weight_kg' => '2.500']]);
        $result = $service->recalculateFromActuals($order->id);

        $this->assertSame('2.500', $item->fresh()->actual_weight_kg);
        $this->assertSame('1.000', $item->fresh()->quantity);
        $this->assertSame('2.500', $result->lines['items'][0]['quantity']);
    }

    public function test_actuals_cannot_update_an_order_item_owned_by_another_order(): void
    {
        $order = Order::factory()->create();
        $foreignItem = OrderItem::factory()->create(['unit' => 'piece']);

        try {
            app(CatalogOrderPricingService::class)->recordActuals($order->id, [['order_item_id' => $foreignItem->id, 'actual_quantity' => '2.000']]);
            $this->fail('Expected cross-order actuals to be rejected.');
        } catch (ValidationException) {
            $this->assertNull($foreignItem->fresh()->actual_quantity);
        }
    }

    public function test_actuals_roll_back_when_duplicate_or_incorrect_measurement_is_supplied(): void
    {
        $order = Order::factory()->create();
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'unit' => 'piece']);
        $service = app(CatalogOrderPricingService::class);

        try {
            $service->recordActuals($order->id, [
                ['order_item_id' => $item->id, 'actual_quantity' => '2.000'],
                ['order_item_id' => $item->id, 'actual_quantity' => '3.000'],
            ]);
            $this->fail('Expected duplicate actual item to be rejected.');
        } catch (ValidationException) {
            $this->assertNull($item->fresh()->actual_quantity);
        }

        $this->expectException(ValidationException::class);
        $service->recordActuals($order->id, [['order_item_id' => $item->id, 'actual_weight_kg' => '2.000']]);
    }
}
