<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class RegisterOnboardingTest extends IdentityTestCase
{
    public function test_register_without_a_password_creates_an_account_with_a_random_one(): void
    {
        $email = 'onboarding@example.com';
        $code = $this->otpCodeFor($email);

        $response = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'first_name' => 'Mona',
            'last_name' => 'Ali',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $user = User::where('email', $email)->firstOrFail();

        $this->assertSame('Mona Ali', $user->name);
        $this->assertNotEmpty($user->password);
        $this->assertFalse(Hash::check('', $user->password));
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertTrue($user->hasRole('customer'));
    }

    public function test_passwordless_account_can_set_a_password_and_then_log_in(): void
    {
        $email = 'setpassword@example.com';
        $code = $this->otpCodeFor($email);

        $token = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'first_name' => 'Omar',
            'last_name' => 'Hassan',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated()->json('data.token');

        $this->withToken($token)->putJson('/api/v1/auth/password', [
            'password' => 'chosen-secret-1',
            'password_confirmation' => 'chosen-secret-1',
        ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'chosen-secret-1',
        ])->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_register_requires_a_name_or_both_name_parts(): void
    {
        $email = 'noname@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_register_accepts_first_name_only_and_builds_the_display_name(): void
    {
        $email = 'firstonly@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'first_name' => 'Salma',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $this->assertSame('Salma', User::where('email', $email)->firstOrFail()->name);
    }

    public function test_register_ignores_a_blank_name_when_name_parts_are_present(): void
    {
        $email = 'blankname@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'name' => '',
            'first_name' => 'Yara',
            'last_name' => 'Mahmoud',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $this->assertSame('Yara Mahmoud', User::where('email', $email)->firstOrFail()->name);
    }

    public function test_register_stores_the_gender(): void
    {
        $email = 'gender@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'name' => 'Nour',
            'gender' => 'female',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $this->assertSame('female', User::where('email', $email)->firstOrFail()->gender);
    }

    public function test_register_rejects_an_unknown_gender(): void
    {
        $email = 'badgender@example.com';
        $code = $this->otpCodeFor($email);

        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'name' => 'Nour',
            'gender' => 'unknown',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }
}
