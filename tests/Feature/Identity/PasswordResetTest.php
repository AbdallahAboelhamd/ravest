<?php

namespace Tests\Feature\Identity;

use Illuminate\Support\Facades\Hash;
use Tests\Feature\IdentityTestCase;

class PasswordResetTest extends IdentityTestCase
{
    public function test_password_reset_flow(): void
    {
        $user = $this->makeUser(['email' => 'reset@example.com']);
        $code = $this->otpCodeFor('reset@example.com', 'reset_password');

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'reset@example.com',
            'otp_code' => $code,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_verify_issues_single_use_reset_token(): void
    {
        $this->makeUser(['email' => 'token@example.com']);
        $code = $this->otpCodeFor('token@example.com', 'reset_password');

        $response = $this->postJson('/api/v1/auth/password/verify', [
            'email' => 'token@example.com',
            'otp_code' => $code,
        ])->assertOk();

        $token = $response->json('data.reset_token');
        $this->assertNotEmpty($token);

        // The OTP was consumed — it can no longer be used for reset.
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'token@example.com',
            'otp_code' => $code,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(422);

        // The reset token works exactly once.
        $payload = [
            'email' => 'token@example.com',
            'reset_token' => $token,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ];
        $this->postJson('/api/v1/auth/password/reset', $payload)->assertOk();
        $this->postJson('/api/v1/auth/password/reset', $payload)->assertStatus(422);
    }

    public function test_reset_token_expires_after_ten_minutes(): void
    {
        $this->makeUser(['email' => 'ttl@example.com']);
        $code = $this->otpCodeFor('ttl@example.com', 'reset_password');

        $token = $this->postJson('/api/v1/auth/password/verify', [
            'email' => 'ttl@example.com',
            'otp_code' => $code,
        ])->assertOk()->json('data.reset_token');

        $this->travel(11)->minutes();

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'ttl@example.com',
            'reset_token' => $token,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(422);
    }

    public function test_reset_token_is_bound_to_its_email(): void
    {
        $this->makeUser(['email' => 'owner@example.com']);
        $this->makeUser(['email' => 'attacker@example.com']);
        $code = $this->otpCodeFor('owner@example.com', 'reset_password');

        $token = $this->postJson('/api/v1/auth/password/verify', [
            'email' => 'owner@example.com',
            'otp_code' => $code,
        ])->assertOk()->json('data.reset_token');

        // Presenting the token with a different email must fail.
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'attacker@example.com',
            'reset_token' => $token,
            'password' => 'hacked12345',
            'password_confirmation' => 'hacked12345',
        ])->assertStatus(422);
    }

    public function test_otp_locks_after_max_attempts(): void
    {
        $this->makeUser(['email' => 'lock@example.com']);
        $code = $this->otpCodeFor('lock@example.com', 'reset_password');

        $payload = [
            'email' => 'lock@example.com',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ];

        // Five wrong guesses exhaust the attempt counter.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/password/reset', $payload + ['otp_code' => '000000'])
                ->assertStatus(422);
        }

        // Even the correct code is now rejected.
        $this->postJson('/api/v1/auth/password/reset', $payload + ['otp_code' => $code])
            ->assertStatus(422);
    }

    public function test_consumed_otp_cannot_be_reused(): void
    {
        $this->makeUser(['email' => 'reuse@example.com']);
        $code = $this->otpCodeFor('reuse@example.com', 'reset_password');

        $payload = [
            'email' => 'reuse@example.com',
            'otp_code' => $code,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ];

        $this->postJson('/api/v1/auth/password/reset', $payload)->assertOk();
        $this->postJson('/api/v1/auth/password/reset', $payload)->assertStatus(422);
    }

    public function test_forgot_password_does_not_leak_account_existence(): void
    {
        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => 'ghost@example.com',
        ])->assertOk();

        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => 'also-ghost@example.com',
        ])->assertOk();
    }
}
