<?php

namespace Tests\Feature;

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
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_requires_confirmation(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_stores_a_hash_and_never_the_plain_value(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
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

    public function test_change_password_writes_an_audit_entry(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_updated',
            'subject_type' => $user->getMorphClass(),
            'subject_id' => $user->id,
        ]);
    }

    /**
     * Known risk accepted on 2026-12-05: the endpoint never verifies the
     * current password, so a stolen bearer token is enough to take over an
     * account. The behaviour is pinned by this test so that any future fix is
     * a deliberate product decision rather than an accidental regression.
     */
    public function test_change_password_does_not_require_the_current_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));
    }

    /**
     * Known risk accepted on 2026-12-05: changing the password does not revoke
     * other personal access tokens, so existing sessions survive the change.
     */
    public function test_change_password_keeps_other_tokens_alive(): void
    {
        $user = $this->makeUser();
        $other = $user->createToken('other-device')->plainTextToken;

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($other)->getJson('/api/v1/auth/me')->assertOk();
    }
}
