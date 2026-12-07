<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

class DeviceTest extends IdentityTestCase
{
    public function test_device_registration_upserts(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-abc',
            'platform' => 'android',
            'device_id' => 'device-1',
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-abc',
            'platform' => 'ios',
        ])->assertCreated();

        $this->assertSame(1, $user->devices()->count());
        $this->assertSame('ios', $user->devices()->first()->platform);
    }

    public function test_an_fcm_token_registered_to_another_user_cannot_be_rebound(): void
    {
        $owner = $this->makeUser();
        $ownerToken = $owner->createToken('api')->plainTextToken;
        $this->withToken($ownerToken)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-shared',
            'platform' => 'android',
        ])->assertCreated();

        // Sanctum caches the resolved user per guard — forget it so the
        // second token authenticates as the other user.
        $this->app['auth']->forgetGuards();

        $other = $this->makeUser();
        $otherToken = $other->createToken('api')->plainTextToken;
        $this->withToken($otherToken)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-shared',
            'platform' => 'ios',
        ])->assertStatus(409);

        $this->assertSame($owner->id, $owner->devices()->first()->user_id);
        $this->assertSame(0, $other->devices()->count());
    }
}
