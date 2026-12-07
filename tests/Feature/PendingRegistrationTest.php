<?php

namespace Tests\Feature;

use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class PendingRegistrationTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function beginRegistration(array $overrides = []): array
    {
        $response = $this->postJson('/api/v1/auth/register', array_merge([
            'email' => 'pending@example.com',
            'first_name' => 'Mona',
            'last_name' => 'Ali',
            'password' => 'chosen-secret-1',
            'password_confirmation' => 'chosen-secret-1',
            'role' => 'customer',
        ], $overrides))->assertCreated();

        return [$response->json('data.registration_token'), $response];
    }

    public function test_register_without_otp_creates_no_user_and_no_sanctum_token(): void
    {
        [$token, $response] = $this->beginRegistration();

        $this->assertIsString($token);
        $this->assertArrayNotHasKey('token', $response->json('data'));
        $this->assertDatabaseMissing('users', ['email' => 'pending@example.com']);
        $this->assertDatabaseHas('pending_registrations', ['email' => 'pending@example.com']);
        $this->assertDatabaseHas('otp_codes', ['email' => 'pending@example.com', 'purpose' => 'register']);
    }

    public function test_confirm_with_the_correct_otp_creates_a_verified_user_and_token(): void
    {
        [$token] = $this->beginRegistration();
        $code = $this->otpCodeFor('pending@example.com');

        $response = $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => $code,
        ])->assertCreated();

        $user = User::where('email', 'pending@example.com')->firstOrFail();

        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Mona Ali', $user->name);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertNotNull($user->password_set_at);
        $this->assertTrue(Hash::check('chosen-secret-1', $user->password));
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertNotNull($user->fresh()->password_set_at);

        // The chosen password logs in directly.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'pending@example.com',
            'password' => 'chosen-secret-1',
        ])->assertOk();
    }

    public function test_confirm_rejects_a_wrong_otp_and_keeps_the_pending_registration(): void
    {
        [$token] = $this->beginRegistration();
        $this->otpCodeFor('pending@example.com');

        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => '000000',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => 'pending@example.com']);
        $this->assertDatabaseHas('pending_registrations', [
            'email' => 'pending@example.com',
            'consumed_at' => null,
        ]);
    }

    public function test_confirm_rejects_an_unknown_or_consumed_token(): void
    {
        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => 'bogus-token',
            'otp_code' => '123456',
        ])->assertUnprocessable();

        [$token] = $this->beginRegistration();
        $code = $this->otpCodeFor('pending@example.com');

        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => $code,
        ])->assertCreated();

        // Second confirm with the same token must fail — single use.
        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => $code,
        ])->assertUnprocessable();

        $this->assertSame(1, User::where('email', 'pending@example.com')->count());
    }

    public function test_restarting_registration_supersedes_the_previous_token(): void
    {
        [$firstToken] = $this->beginRegistration();
        [$secondToken] = $this->beginRegistration(['first_name' => 'Sara']);

        $this->assertNotSame($firstToken, $secondToken);

        $code = $this->otpCodeFor('pending@example.com');

        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $firstToken,
            'otp_code' => $code,
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $secondToken,
            'otp_code' => $code,
        ])->assertCreated();

        $this->assertSame('Sara Ali', User::where('email', 'pending@example.com')->firstOrFail()->name);
    }

    public function test_passwordless_pending_registration_still_allows_first_time_password_set(): void
    {
        [$token] = $this->beginRegistration([
            'password' => null,
            'password_confirmation' => null,
        ]);
        $code = $this->otpCodeFor('pending@example.com');

        $authToken = $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => $code,
        ])->assertCreated()->json('data.token');

        $user = User::where('email', 'pending@example.com')->firstOrFail();
        $this->assertNull($user->password_set_at);

        $this->withToken($authToken)->putJson('/api/v1/auth/password', [
            'password' => 'later-secret-1',
            'password_confirmation' => 'later-secret-1',
        ])->assertOk();

        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_expired_pending_registration_is_rejected(): void
    {
        [$token] = $this->beginRegistration();
        PendingRegistration::query()->update(['expires_at' => now()->subMinute()]);
        $code = $this->otpCodeFor('pending@example.com');

        $this->postJson('/api/v1/auth/register/confirm', [
            'registration_token' => $token,
            'otp_code' => $code,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => 'pending@example.com']);
    }

    public function test_pending_payload_never_stores_the_plaintext_password(): void
    {
        $this->beginRegistration();

        $pending = PendingRegistration::where('email', 'pending@example.com')->firstOrFail();

        $this->assertStringNotContainsString('chosen-secret-1', json_encode($pending->payload));
        $this->assertTrue(Hash::check('chosen-secret-1', $pending->payload['password_hash']));
    }
}
