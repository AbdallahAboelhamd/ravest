<?php

namespace Tests\Feature\Identity;

use App\Models\Device;
use Tests\Feature\IdentityTestCase;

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

    public function test_customer_can_update_location_and_gender(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->patchJson('/api/v1/auth/me', [
                'gender' => 'female',
                'city' => 'Riyadh',
                'district' => 'Al Olaya',
                'lat' => 24.7136,
                'lng' => 46.6753,
            ])
            ->assertOk()
            ->assertJsonPath('data.city', 'Riyadh');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'gender' => 'female',
            'city' => 'Riyadh',
            'district' => 'Al Olaya',
        ]);
    }

    public function test_invalid_gender_and_out_of_range_coordinates_are_rejected(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->patchJson('/api/v1/auth/me', ['gender' => 'other'])
            ->assertUnprocessable();
        $this->actingAs($user)->patchJson('/api/v1/auth/me', ['lat' => 999])
            ->assertUnprocessable();
    }

    public function test_user_can_change_email_after_otp_to_the_new_address(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change', ['email' => 'New@Example.com'])
            ->assertOk();

        // The OTP is bound to the NEW address — the old mailbox gets nothing.
        $this->otpCodeFor('new@example.com', 'email_change');

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change/confirm', ['otp_code' => '123456'])
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com');

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.email_changed', 'subject_id' => $user->id]);
    }

    public function test_email_change_requires_pending_request_and_valid_otp(): void
    {
        $user = $this->makeUser();

        // Confirm without requesting first.
        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change/confirm', ['otp_code' => '123456'])
            ->assertUnprocessable();

        // Taken addresses are rejected up front.
        $other = $this->makeUser();
        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change', ['email' => $other->email])
            ->assertUnprocessable();

        // Wrong code does not move the email.
        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change', ['email' => 'fresh@example.com'])
            ->assertOk();
        $this->otpCodeFor('fresh@example.com', 'email_change');
        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/change/confirm', ['otp_code' => '000000'])
            ->assertUnprocessable();
        $this->assertNotSame('fresh@example.com', $user->fresh()->email);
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
