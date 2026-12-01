<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Support\Audit;

class AuditLogApiTest extends AdminTestCase
{
    public function test_viewer_requires_audit_view_permission(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'audit.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/audit-logs')->assertOk();
    }

    public function test_recorded_actions_show_up_with_their_diffs(): void
    {
        $user = $this->userWithRole(UserRole::Customer);
        $this->actingAs($user);
        Audit::record('user.updated', $user, ['name' => 'Old'], ['name' => 'New']);

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'audit.view');
        $response = $this->actingAs($viewer)->getJson('/api/v1/admin/audit-logs?action=user.updated')->assertOk();

        $row = collect($response->json('data'))->firstWhere('action', 'user.updated');
        $this->assertNotNull($row);
        $this->assertSame('Old', $row['old_value']['name']);
        $this->assertSame('New', $row['new_value']['name']);
        $this->assertNotNull($row['actor_user_id']);
    }

    public function test_subject_filter_scopes_the_listing(): void
    {
        $user = $this->userWithRole(UserRole::Customer);
        Audit::record('user.updated', $user, null, ['name' => 'X']);
        Audit::record('settings.updated', 'setting', null, ['value' => 4]);

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'audit.view');
        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/admin/audit-logs?subject_type=setting')
            ->assertOk();

        $actions = collect($response->json('data'))->pluck('action')->all();
        $this->assertContains('settings.updated', $actions);
        $this->assertNotContains('user.updated', $actions);
    }
}
