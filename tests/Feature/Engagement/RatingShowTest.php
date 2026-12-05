<?php

namespace Tests\Feature\Engagement;

use Modules\Engagement\Models\Rating;

class RatingShowTest extends EngagementTestCase
{
    public function test_order_owner_sees_ratings(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);

        Rating::factory()->create([
            'order_id' => $order->id,
            'rater_id' => $customer->id,
            'score' => 5,
        ]);

        $this->actingAs($customer)
            ->getJson("/api/v1/orders/{$order->id}/ratings")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.score', 5);
    }

    public function test_other_customer_cannot_see_ratings(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $order = $this->makeOrder($owner);

        Rating::factory()->create([
            'order_id' => $order->id,
            'rater_id' => $owner->id,
            'score' => 5,
        ]);

        $this->actingAs($other)
            ->getJson("/api/v1/orders/{$order->id}/ratings")
            ->assertForbidden();
    }

    public function test_ratings_show_requires_auth(): void
    {
        $this->getJson('/api/v1/orders/1/ratings')->assertUnauthorized();
    }
}
