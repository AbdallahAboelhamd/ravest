<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

use App\Models\Device;
use App\Models\User;

class ProfileApiTest extends IdentityTestCase
{
    public function test_customer_can_update_own_name_and_phone(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->patchJson('/api/v1/auth/me', [
                'name' => 'Updated Name',
                'phone' => '0500000001',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.phone', '0500000001');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'phone' => '0500000001',
        ]);
    }

    public function test_customer_can_update_locale(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->patchJson('/api/v1/auth/me', ['locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.locale', 'en');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'locale' => 'en']);
    }

    public function test_duplicate_phone_is_rejected(): void
    {
        $owner = $this->makeUser(['phone' => '0500000002']);
        $user = $this->makeUser();

        $this->actingAs($user)
            ->patchJson('/api/v1/auth/me', ['phone' => '0500000002'])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['id' => $user->id, 'phone' => '0500000002']);
    }

    public function test_invalid_locale_is_rejected(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->patchJson('/api/v1/auth/me', ['locale' => 'fr'])
            ->assertUnprocessable();
    }

    public function test_update_me_requires_auth(): void
    {
        $this->patchJson('/api/v1/auth/me', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_customer_can_delete_own_device(): void
    {
        $user = $this->makeUser();
        $device = Device::create([
            'user_id' => $user->id,
            'fcm_token' => 'fcm-token-1',
            'platform' => 'android',
            'device_id' => 'dev-1',
        ]);

        $this->actingAs($user)
            ->deleteJson("/api/v1/auth/devices/{$device->id}")
            ->assertOk()
            ->assertJsonPath('data.message', 'Device removed.');

        $this->assertDatabaseMissing('devices', ['id' => $device->id]);
    }

    public function test_customer_cannot_delete_another_users_device(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $device = Device::create([
            'user_id' => $owner->id,
            'fcm_token' => 'fcm-token-2',
            'platform' => 'ios',
            'device_id' => 'dev-2',
        ]);

        $this->actingAs($other)
            ->deleteJson("/api/v1/auth/devices/{$device->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('devices', ['id' => $device->id]);
    }

    public function test_delete_device_requires_auth(): void
    {
        $this->deleteJson('/api/v1/auth/devices/1')->assertUnauthorized();
    }
}
