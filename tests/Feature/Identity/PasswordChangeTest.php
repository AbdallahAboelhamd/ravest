<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PasswordChangeTest extends IdentityTestCase
{
    public function test_change_password_requires_authentication(): void
    {
        $this->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertUnauthorized();
    }

    public function test_change_password_rejects_a_short_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_requires_confirmation(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'new-secret-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_requires_the_current_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_change_password_rejects_a_wrong_current_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_first_time_password_set_needs_no_current_password(): void
    {
        // OTP-only registrations have password_set_at = null (random hash).
        $user = $this->makeUser(['password_set_at' => null]);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_change_password_stores_a_hash_and_never_the_plain_value(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $stored = DB::table('users')->where('id', $user->id)->value('password');

        $this->assertIsString($stored);
        $this->assertNotSame('new-secret-123', $stored);
        $this->assertTrue(Hash::check('new-secret-123', $stored));
    }

    public function test_new_password_works_for_login_and_the_old_one_stops_working(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'new-secret-123',
        ])->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_change_password_revokes_other_tokens_but_keeps_the_current_one(): void
    {
        $user = $this->makeUser();
        $current = $user->createToken('current-device')->plainTextToken;
        $other = $user->createToken('other-device')->plainTextToken;

        $this->withToken($current)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        // The token used for the change still works.
        $this->withToken($current)->getJson('/api/v1/auth/me')->assertOk();

        // Every other device token is revoked. Guards cache their resolved
        // user across requests in a single test, so forget them between calls.
        $this->app['auth']->forgetGuards();
        $this->withToken('bogus|token')->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_change_password_writes_an_audit_entry(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'password123',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_updated',
            'subject_type' => $user->getMorphClass(),
            'subject_id' => $user->id,
        ]);
    }
}
