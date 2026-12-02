<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Mail\OtpCodeMail;

class AuthTest extends IdentityTestCase
{
    public function test_otp_send_creates_hashed_code_and_sends_mail(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => 'new@example.com',
            'purpose' => 'register',
        ])->assertOk();

        $otp = OtpCode::where('email', 'new@example.com')->first();
        $this->assertNotNull($otp);
        $this->assertNotSame('123456', $otp->code_hash);
        Mail::assertSent(OtpCodeMail::class);
    }

    public function test_otp_send_is_rate_limited(): void
    {
        Mail::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/otp/send', [
                'email' => 'rl@example.com',
                'purpose' => 'register',
            ])->assertOk();
        }

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => 'rl@example.com',
            'purpose' => 'register',
        ])->assertStatus(429);
    }

    public function test_register_with_valid_otp_creates_customer_and_returns_token(): void
    {
        $email = 'customer@example.com';
        $code = $this->otpCodeFor($email);

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Customer',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'locale' => 'ar',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $user = User::where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertArrayHasKey('token', $res->json('data'));
    }

    public function test_register_rejects_invalid_otp(): void
    {
        $email = 'badotp@example.com';
        $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'X',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'otp_code' => '000000',
            'role' => 'customer',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_rejects_invalid_or_missing_role(): void
    {
        $email = 'norole@example.com';
        $code = $this->otpCodeFor($email);

        $payload = [
            'name' => 'No Role',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'otp_code' => $code,
        ];

        $this->postJson('/api/v1/auth/register', $payload)->assertUnprocessable();

        $this->postJson('/api/v1/auth/register', $payload + ['role' => 'admin'])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_assigns_driver_and_laundry_roles(): void
    {
        foreach (['driver', 'laundry'] as $role) {
            $email = "{$role}@example.com";
            $code = $this->otpCodeFor($email);

            $this->postJson('/api/v1/auth/register', [
                'name' => ucfirst($role),
                'email' => $email,
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'otp_code' => $code,
                'role' => $role,
            ])->assertCreated();

            $this->assertTrue(User::where('email', $email)->first()->hasRole($role));
        }
    }

    public function test_register_rejects_duplicate_email(): void
    {
        $this->makeUser(['email' => 'dup@example.com']);
        $code = $this->otpCodeFor('dup@example.com');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Dup',
            'email' => 'dup@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertUnprocessable();
    }

    public function test_login_returns_token_and_me_works(): void
    {
        $this->makeUser(['email' => 'login@example.com']);

        $res = $this->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'password123',
        ])->assertOk();

        $token = $res->json('data.token');
        $this->assertNotEmpty($token);

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'login@example.com');
    }

    public function test_login_rejects_wrong_password(): void
    {
        $this->makeUser(['email' => 'wrong@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'wrong@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    public function test_logout_revokes_token(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // Guards are cached per app instance in tests — forget so the deleted
        // token is actually re-resolved on the next request.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
