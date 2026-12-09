<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Notifications\Models\Notification;
use Tests\TestCase;

class NotificationIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_only_own_notifications(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        Notification::factory()->count(3)->create(['user_id' => $owner->id]);
        Notification::factory()->create(['user_id' => $other->id]);

        $this->actingAs($owner)
            ->getJson('/api/v1/customer/notifications')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_notifications_are_paginated(): void
    {
        $user = User::factory()->create();
        Notification::factory()->count(35)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/customer/notifications')
            ->assertOk()
            ->assertJsonCount(30, 'data')
            ->assertJsonPath('meta.current_page', 1);
    }

    public function test_notifications_index_requires_auth(): void
    {
        $this->getJson('/api/v1/customer/notifications')->assertUnauthorized();
    }
}
