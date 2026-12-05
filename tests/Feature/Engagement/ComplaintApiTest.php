<?php

namespace Tests\Feature\Engagement;

use Modules\Engagement\Models\Complaint;
use Modules\Engagement\Models\Order;

class ComplaintApiTest extends EngagementTestCase
{
    public function test_customer_sees_only_own_complaints(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $ownOrder = $this->makeOrder($owner);
        $otherOrder = $this->makeOrder($other);

        Complaint::factory()->create([
            'user_id' => $owner->id,
            'order_id' => $ownOrder->id,
            'category' => 'damaged_items',
            'description' => 'My complaint.',
        ]);
        Complaint::factory()->create([
            'user_id' => $other->id,
            'order_id' => $otherOrder->id,
            'category' => 'late_delivery',
            'description' => "Not {$owner->id}'s.",
        ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/customer/complaints')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category', 'damaged_items');
    }

    public function test_customer_cannot_see_another_users_complaint(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $order = $this->makeOrder($other);
        $complaint = Complaint::factory()->create([
            'user_id' => $other->id,
            'order_id' => $order->id,
            'category' => 'damaged_items',
            'description' => 'Someone else complaint.',
        ]);

        $this->actingAs($owner)
            ->getJson("/api/v1/customer/complaints/{$complaint->id}")
            ->assertForbidden();
    }

    public function test_customer_can_see_own_complaint(): void
    {
        $owner = $this->makeCustomer();
        $order = $this->makeOrder($owner);
        $complaint = Complaint::factory()->create([
            'user_id' => $owner->id,
            'order_id' => $order->id,
            'category' => 'damaged_items',
            'description' => 'My complaint.',
        ]);

        $this->actingAs($owner)
            ->getJson("/api/v1/customer/complaints/{$complaint->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $complaint->id)
            ->assertJsonPath('data.category', 'damaged_items');
    }

    public function test_complaints_index_requires_auth(): void
    {
        $this->getJson('/api/v1/customer/complaints')->assertUnauthorized();
    }

    public function test_complaint_show_requires_auth(): void
    {
        $this->getJson('/api/v1/customer/complaints/1')->assertUnauthorized();
    }
}
