<?php

namespace Tests\Feature\Engagement;

use App\Enums\OrderStatus;
use Illuminate\Support\Facades\Event;
use Modules\Engagement\Enums\RatingsTargetType;
use Modules\Engagement\Events\RatingSubmitted;
use Modules\Engagement\Models\Rating;
use Modules\Engagement\Services\RatingService;
use Modules\Logistics\Enums\DriverAssignmentStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use RuntimeException;

class RatingTest extends EngagementTestCase
{
    public function test_customer_can_rate_a_delivered_order_laundry(): void
    {
        Event::fake([RatingSubmitted::class]);
        $customer = $this->makeCustomer();
        $order = $this->deliverOrder($this->makeOrder($customer));

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/rate", [
                'target_type' => 'laundry',
                'score' => 5,
                'comment' => 'Great service',
            ])
            ->assertCreated()
            ->assertJsonPath('data.score', 5)
            ->assertJsonPath('data.target_type', 'laundry');

        $rating = Rating::where('order_id', $order->id)->sole();
        $this->assertSame($order->laundry_id, $rating->target_id);
        $this->assertSame('customer', $rating->rater_type->value);

        Event::assertDispatched(RatingSubmitted::class, fn (RatingSubmitted $e) => $e->ratingId === $rating->id
            && $e->orderId === $order->id
            && $e->targetType === 'laundry'
            && $e->score === 5);
    }

    public function test_rating_a_driver_resolves_the_delivery_driver_server_side(): void
    {
        Event::fake([RatingSubmitted::class]);
        $customer = $this->makeCustomer();
        $driver = Driver::factory()->create();
        $order = $this->deliverOrder($this->makeOrder($customer));

        DriverAssignment::create([
            'order_id' => $order->id,
            'driver_id' => $driver->id,
            'leg' => 'delivery',
            'status' => DriverAssignmentStatus::Completed,
            'assigned_by' => 'manual',
            'trip_fee_snapshot' => '15.00',
        ]);

        $rating = app(RatingService::class)->submit($order->id, $customer->id, RatingsTargetType::Driver, 4);

        $this->assertSame($driver->id, $rating->target_id);
        $this->assertSame(RatingsTargetType::Driver, $rating->target_type);
    }

    public function test_only_delivered_orders_can_be_rated(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer); // still in flight
        $this->assertNotSame(OrderStatus::Delivered, $order->status);

        $this->expectException(RuntimeException::class);
        app(RatingService::class)->submit($order->id, $customer->id, RatingsTargetType::Laundry, 5);
    }

    public function test_one_rating_per_order_per_target(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->deliverOrder($this->makeOrder($customer));

        app(RatingService::class)->submit($order->id, $customer->id, RatingsTargetType::Laundry, 5);

        $this->expectException(RuntimeException::class);
        app(RatingService::class)->submit($order->id, $customer->id, RatingsTargetType::Laundry, 4);
    }

    public function test_customer_cannot_rate_someone_elses_order(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $order = $this->deliverOrder($this->makeOrder($owner));

        $this->actingAs($other)
            ->postJson("/api/v1/orders/{$order->id}/rate", ['target_type' => 'laundry', 'score' => 5])
            ->assertForbidden();
        $this->assertSame(0, Rating::count());
    }

    public function test_score_must_be_between_1_and_5(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->deliverOrder($this->makeOrder($customer));

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/rate", ['target_type' => 'laundry', 'score' => 6])
            ->assertUnprocessable();

        $this->expectException(RuntimeException::class);
        app(RatingService::class)->submit($order->id, $customer->id, RatingsTargetType::Laundry, 0);
    }
}
