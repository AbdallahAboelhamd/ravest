<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Mail\OtpCodeMail;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\RolesAndPermissionsSeeder::class, \Database\Seeders\SettingsSeeder::class]);
    }

    private function makeUser(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make('password123'),
            'status' => 'active',
        ], $attrs));
    }

    private function otpCodeFor(string $email, string $purpose = 'register'): string
    {
        // Bypass mail — create the OTP row directly with a known code.
        $code = '123456';
        OtpCode::create([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
        ]);

        return $code;
    }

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
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        $user = $this->makeUser(['email' => 'dup@example.com']);
        $code = $this->otpCodeFor('dup@example.com');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Dup',
            'email' => 'dup@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'otp_code' => $code,
        ])->assertUnprocessable();
    }

    public function test_login_returns_token_and_me_works(): void
    {
        $user = $this->makeUser(['email' => 'login@example.com']);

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

    public function test_addresses_crud_with_ownership(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $res = $this->withToken($token)->postJson('/api/v1/addresses', [
            'label' => 'home',
            'line1' => 'King Fahd Rd',
            'city' => 'Hail',
            'district' => 'Al Salam',
            'lat' => 27.5,
            'lng' => 41.7,
            'is_default' => true,
        ])->assertCreated();

        $addressId = $res->json('data.id');
        $this->assertDatabaseHas('addresses', ['id' => $addressId, 'is_default' => 1]);

        // Second default address clears the first.
        $this->withToken($token)->postJson('/api/v1/addresses', [
            'label' => 'work',
            'line1' => 'Other St',
            'city' => 'Hail',
            'district' => 'Al Rehab',
            'lat' => 27.6,
            'lng' => 41.8,
            'is_default' => true,
        ])->assertCreated();

        $this->assertSame(1, Address::where('is_default', true)->where('user_id', $user->id)->count());

        // Other user cannot touch it. Forget cached guards so the second
        // token actually re-resolves to the other user.
        $otherToken = $other->createToken('api')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->patchJson("/api/v1/addresses/{$addressId}", [
            'label' => 'work',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/addresses/{$addressId}")->assertOk();
        $this->assertSoftDeleted('addresses', ['id' => $addressId]);
    }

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
