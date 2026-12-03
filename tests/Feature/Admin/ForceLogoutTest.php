<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;

class ForceLogoutTest extends AdminTestCase
{
    public function test_force_logout_revokes_tokens_and_devices(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'users.force_logout');
        $user = User::factory()->create();
        $user->createToken('api');
        Device::create(['user_id' => $user->id, 'fcm_token' => 'tok-1', 'platform' => 'android']);

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$user->id}/force-logout", [
            'reason' => 'compromised account',
        ])->assertOk()
            ->assertJsonPath('data.revoked_tokens', 1)
            ->assertJsonPath('data.removed_devices', 1);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, $user->devices()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.force_logged_out', 'subject_id' => $user->id]);
    }

    public function test_force_logout_requires_reason_and_permission(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'users.force_logout');
        $user = User::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$user->id}/force-logout", [])
            ->assertUnprocessable();

        // admin_staff does not hold users.force_logout.
        $staff = $this->userWithRole(UserRole::AdminStaff);
        $this->actingAs($staff)->postJson("/api/v1/admin/users/{$user->id}/force-logout", [
            'reason' => 'test',
        ])->assertForbidden();
    }
}
