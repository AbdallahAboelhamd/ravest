<?php

namespace Tests\Feature\Orders;

use App\Enums\UserRole;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryZone;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;
use Modules\Catalog\Models\ServiceZone;
use Modules\Orders\Events\OrderPlaced;
use Modules\Orders\Models\Order;

class OrderCreationTest extends OrderTestCase
{
    public function test_customer_places_cash_order_and_only_platform_fee_is_charged_online(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $pickup = $this->addressFor($customer, '27.5000000', '41.5000000');
        $delivery = $this->addressFor($customer, '27.6000000', '41.6000000');
        $pickupZone = ServiceZone::factory()->create(['center_lat' => '27.5000000', 'center_lng' => '41.5000000']);
        $deliveryZone = ServiceZone::factory()->create(['center_lat' => '27.6000000', 'center_lng' => '41.6000000']);
        $laundry = Laundry::factory()->create(['status' => 'approved', 'is_open' => true]);
        LaundryZone::factory()->create(['laundry_id' => $laundry->id, 'service_zone_id' => $pickupZone->id]);
        LaundryZone::factory()->create(['laundry_id' => $laundry->id, 'service_zone_id' => $deliveryZone->id]);
        $service = Service::factory()->create(['laundry_id' => $laundry->id, 'unit' => 'kg', 'min_order_amount' => '0.00']);
        ServicePrice::factory()->create([
            'laundry_id' => $laundry->id, 'service_id' => $service->id,
            'garment_type_id' => null, 'price' => '12.50', 'is_active' => true,
        ]);
        Event::fake([OrderPlaced::class]);

        $payload = [
            'laundry_id' => $laundry->id,
            'pickup_address_id' => $pickup->id,
            'delivery_address_id' => $delivery->id,
            'items' => [['service_id' => $service->id, 'quantity' => '2.000']],
        ];
        $headers = ['Idempotency-Key' => 'order-customer-0001'];
        $response = $this->actingAs($customer)->postJson('/api/v1/customer/orders', $payload, $headers);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'awaiting_laundry_accept')
            ->assertJsonPath('data.totals.cash_amount_due', '35.00');
        $order = Order::query()->firstOrFail();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'customer_id' => $customer->id,
            'cash_amount_due' => '35.00', 'platform_fee' => '3.00', 'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'type' => 'charge', 'amount' => '3.00']);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'unit_price' => '12.50', 'line_total' => '25.00']);
        Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $event): bool => $event->orderId === $order->id);

        $this->postJson('/api/v1/customer/orders', $payload, $headers)->assertCreated();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_customer_cannot_place_order_using_foreign_address(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $other = $this->userWithRole(UserRole::Customer);
        $foreignAddress = $this->addressFor($other, '27.5000000', '41.5000000');
        $ownAddress = $this->addressFor($customer, '27.6000000', '41.6000000');
        $laundry = Laundry::factory()->create(['status' => 'approved', 'is_open' => true]);
        $service = Service::factory()->create(['laundry_id' => $laundry->id]);
        $garment = GarmentType::factory()->create();

        $payload = [
            'laundry_id' => $laundry->id,
            'pickup_address_id' => $foreignAddress->id,
            'delivery_address_id' => $ownAddress->id,
            'items' => [['service_id' => $service->id, 'garment_type_id' => $garment->id, 'quantity' => 1]],
        ];
        $this->actingAs($customer)->postJson('/api/v1/customer/orders', $payload, ['Idempotency-Key' => 'order-customer-0002'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('addresses');

        $payload['pickup_address_id'] = 999999;
        $this->postJson('/api/v1/customer/orders', $payload, ['Idempotency-Key' => 'order-customer-0003'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('addresses');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_requires_idempotency_key(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)->postJson('/api/v1/customer/orders', [])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    }

    public function test_unauthenticated_request_receives_unauthorized(): void
    {
        $this->postJson('/api/v1/customer/orders', [])->assertUnauthorized();
    }

    public function test_non_customer_role_cannot_create_order(): void
    {
        $driver = $this->userWithRole(UserRole::Driver);

        $this->actingAs($driver)->postJson('/api/v1/customer/orders', [])->assertForbidden();
    }
}
