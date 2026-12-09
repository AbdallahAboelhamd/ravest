<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\IdentityTestCase;

class RegisterOnboardingTest extends IdentityTestCase
{
    private function registerPayload(string $email, array $overrides = []): array
    {
        return array_merge([
            'email' => $email,
            'first_name' => 'Mona',
            'last_name' => 'Ali',
            'password' => 'chosen-secret-1',
            'password_confirmation' => 'chosen-secret-1',
            'role' => 'customer',
        ], $overrides);
    }

    public function test_register_requires_a_password(): void
    {
        $email = 'nopassword@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'password' => null,
            'password_confirmation' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseMissing('pending_registrations', ['email' => $email]);
    }

    public function test_register_with_valid_otp_and_password_creates_a_verified_account(): void
    {
        $email = 'onboarding@example.com';
        $code = $this->otpCodeFor($email);

        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
        ]))->assertCreated();

        $user = User::where('email', $email)->firstOrFail();

        $this->assertSame('Mona Ali', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->password_set_at);
        $this->assertTrue(Hash::check('chosen-secret-1', $user->password));
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertTrue($user->hasRole('customer'));
    }

    public function test_register_requires_a_name_or_both_name_parts(): void
    {
        $email = 'noname@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'name' => null,
            'first_name' => null,
            'last_name' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_accepts_first_name_only_and_builds_the_display_name(): void
    {
        $email = 'firstonly@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'last_name' => null,
        ]))->assertCreated();

        $this->assertSame('Mona', User::where('email', $email)->firstOrFail()->name);
    }

    public function test_register_ignores_a_blank_name_when_name_parts_are_present(): void
    {
        $email = 'blankname@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'name' => '',
            'first_name' => 'Yara',
            'last_name' => 'Mahmoud',
        ]))->assertCreated();

        $this->assertSame('Yara Mahmoud', User::where('email', $email)->firstOrFail()->name);
    }

    public function test_register_stores_the_gender(): void
    {
        $email = 'gender@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'name' => 'Nour',
            'first_name' => null,
            'last_name' => null,
            'gender' => 'female',
        ]))->assertCreated();

        $this->assertSame('female', User::where('email', $email)->firstOrFail()->gender);
    }

    public function test_register_rejects_an_unknown_gender(): void
    {
        $email = 'badgender@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'name' => 'Nour',
            'first_name' => null,
            'last_name' => null,
            'gender' => 'unknown',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_stores_onboarding_location(): void
    {
        $email = 'located@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', $this->registerPayload($email, [
            'otp_code' => $code,
            'city' => 'Riyadh',
            'district' => 'Al Olaya',
            'lat' => '24.7136',
            'lng' => '46.6753',
        ]))->assertCreated();

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame('Riyadh', $user->city);
        $this->assertSame('Al Olaya', $user->district);
        $this->assertEqualsWithDelta(24.7136, (float) $user->lat, 0.0001);
        $this->assertEqualsWithDelta(46.6753, (float) $user->lng, 0.0001);
    }
}
