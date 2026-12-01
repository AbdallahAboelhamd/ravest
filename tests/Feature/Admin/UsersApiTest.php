<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;

class UsersApiTest extends AdminTestCase
{
    public function test_user_listing_requires_users_view(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/users')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'users.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/users')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_admin_can_show_a_single_user(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'users.view');

        $this->actingAs($viewer)
            ->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.email', $target->email)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_profile_update_requires_users_manage_and_is_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);

        $staff = $this->userWithRole(UserRole::AdminStaff);
        $this->actingAs($staff)->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'New Name'])
            ->assertForbidden();

        $manager = $this->userWithPermission(UserRole::AdminStaff, 'users.manage');
        $this->actingAs($manager)->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'subject_id' => $target->id]);
    }

    public function test_suspending_a_user_requires_users_suspend_and_is_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $suspender = $this->userWithPermission(UserRole::Admin, 'users.suspend');

        $this->actingAs($suspender)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseHas('users', ['id' => $target->id, 'status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status_changed', 'subject_id' => $target->id]);
    }

    public function test_status_change_is_validated(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $suspender = $this->userWithPermission(UserRole::Admin, 'users.suspend');

        $this->actingAs($suspender)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'deleted'])
            ->assertUnprocessable();
    }

    public function test_delete_is_a_soft_delete_and_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');

        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$target->id}")->assertNoContent();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deleted', 'subject_id' => $target->id]);
    }

    public function test_an_admin_cannot_delete_themselves(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');

        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$manager->id}")->assertUnprocessable();
        $this->assertNotSoftDeleted(User::find($manager->id));
    }
}
