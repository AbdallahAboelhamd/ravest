<?php

namespace Tests\Feature\Identity;

use App\Enums\UserRole;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Mail\OtpCodeMail;
use Spatie\Permission\Models\Role;
use Tests\Feature\IdentityTestCase;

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
        Mail::assertQueued(OtpCodeMail::class);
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

    public function test_refresh_rotates_the_token_and_kills_the_old_one(): void
    {
        $user = $this->makeUser();
        $oldToken = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $newToken = $this->withToken($oldToken)
            ->postJson('/api/v1/auth/refresh')
            ->assertOk()
            ->json('data.token');

        $this->assertNotSame($oldToken, $newToken);

        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($newToken)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_admin_tokens_expire_much_sooner_than_customer_tokens(): void
    {
        $admin = $this->makeUser();
        $admin->assignRole(Role::findOrCreate(UserRole::Admin->value, 'web'));

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertOk();

        $adminToken = PersonalAccessToken::query()->latest('id')->firstOrFail();
        $this->assertNotNull($adminToken->expires_at);
        $this->assertEqualsWithDelta(
            now()->addMinutes(1440)->timestamp,
            $adminToken->expires_at->timestamp,
            120,
        );

        $customer = $this->makeUser();
        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'password123',
        ])->assertOk();

        // Customer tokens rely on the global 90-day expiry — no per-token cap.
        $this->assertNull(PersonalAccessToken::query()->latest('id')->firstOrFail()->expires_at);
    }

    public function test_otp_send_rejects_unknown_purpose(): void
    {
        $this->postJson('/api/v1/auth/otp/send', [
            'email' => 'someone@example.com',
            'purpose' => 'verify_email',
        ])->assertUnprocessable();
    }

    public function test_login_throttle_cannot_be_bypassed_by_spoofed_forwarded_for(): void
    {
        // phpunit.xml forces TRUSTED_PROXIES="" so XFF is never trusted in
        // tests: rotating XFF must NOT reset the per-IP login counter.
        // Different emails keep the per-email limiter out of the way.
        for ($i = 0; $i < 5; $i++) {
            $this->withHeader('X-Forwarded-For', "10.9.9.{$i}")
                ->postJson('/api/v1/auth/login', [
                    'email' => "user{$i}@example.com",
                    'password' => 'wrong-password',
                ]);
        }

        $this->withHeader('X-Forwarded-For', '10.9.9.99')
            ->postJson('/api/v1/auth/login', [
                'email' => 'user99@example.com',
                'password' => 'wrong-password',
            ])
            ->assertStatus(429);
    }

    public function test_login_email_limiter_uses_distinct_ips(): void
    {
        // Same email, different REMOTE_ADDR per attempt — isolates the
        // per-email limiter from the per-IP one.
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])
                ->postJson('/api/v1/auth/login', [
                    'email' => 'victim@example.com',
                    'password' => 'wrong-password',
                ]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
            ->postJson('/api/v1/auth/login', [
                'email' => 'victim@example.com',
                'password' => 'wrong-password',
            ])
            ->assertStatus(429);
    }

    public function test_logout_releases_fcm_device_for_this_user_only(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-logout-test',
            'platform' => 'android',
            'device_id' => 'dev-123',
        ])->assertCreated();

        $this->assertSame(1, $user->devices()->count());

        // Logout with device_id -> the device row is deleted.
        $this->withToken($token)->postJson('/api/v1/auth/logout', [
            'device_id' => 'dev-123',
        ])->assertOk();

        $this->assertSame(0, $user->devices()->count());

        // Another user can now register the same FCM token without 409.
        $other = $this->makeUser();
        $otherToken = $other->createToken('api')->plainTextToken;
        $this->withToken($otherToken)->postJson('/api/v1/auth/devices', [
            'fcm_token' => 'fcm-logout-test',
            'platform' => 'ios',
            'device_id' => 'dev-123',
        ])->assertCreated();
    }

    public function test_otp_send_per_email_limit_survives_ip_rotation(): void
    {
        Mail::fake();

        // Five sends to the same email from five different IPs stay under
        // the per-(email+IP) limit but exhaust the per-email ceiling —
        // rotating IPs must not bypass it (red-team L3).
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
                ->postJson('/api/v1/auth/otp/send', [
                    'email' => 'victim@example.com',
                    'purpose' => 'register',
                ])->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson('/api/v1/auth/otp/send', [
                'email' => 'victim@example.com',
                'purpose' => 'register',
            ])->assertStatus(429);
    }
}
