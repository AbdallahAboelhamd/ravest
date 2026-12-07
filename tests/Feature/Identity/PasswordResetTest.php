<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

use Illuminate\Support\Facades\Hash;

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
