<?php

namespace Tests\Feature\Engagement;

use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Engagement\Models\Complaint;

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

    public function test_cannot_open_a_second_open_complaint_for_the_same_order_and_category(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);
        $payload = ['category' => 'damaged_items', 'description' => 'First report.'];

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", $payload)
            ->assertCreated();

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", $payload)
            ->assertStatus(409);

        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_a_different_category_can_stay_open_on_the_same_order(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", [
                'category' => 'damaged_items',
                'description' => 'Torn dress.',
            ])->assertCreated();

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", [
                'category' => 'late_delivery',
                'description' => 'Two hours late.',
            ])->assertCreated();

        $this->assertDatabaseCount('complaints', 2);
    }

    public function test_the_same_category_can_be_reported_again_after_the_first_is_resolved(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);
        $payload = ['category' => 'damaged_items', 'description' => 'First report.'];

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", $payload)
            ->assertCreated();

        Complaint::query()->where('order_id', $order->id)->update([
            'status' => ComplaintStatus::Resolved->value,
            'resolved_at' => now(),
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/complaints", $payload)
            ->assertCreated();

        $this->assertDatabaseCount('complaints', 2);
    }
}
