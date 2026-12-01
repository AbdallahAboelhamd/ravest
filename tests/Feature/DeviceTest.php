<?php

namespace Tests\Feature;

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
}
