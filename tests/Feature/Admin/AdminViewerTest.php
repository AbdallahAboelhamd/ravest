<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;

/**
 * The admin_viewer role sees everything but modifies nothing — oversight
 * access for accountants/auditors without operational powers.
 */
class AdminViewerTest extends AdminTestCase
{
    public function test_viewer_can_read_users_orders_payments_and_reports(): void
    {
        $viewer = $this->userWithRole(UserRole::AdminViewer);

        $this->actingAs($viewer)->getJson('/api/v1/admin/users')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/orders')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/payments')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/payouts')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/reports/daily')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/audit-logs')->assertOk();
        $this->actingAs($viewer)->getJson('/api/v1/admin/system/health')->assertOk();
    }

    public function test_viewer_cannot_modify_anything(): void
    {
        $viewer = $this->userWithRole(UserRole::AdminViewer);
        $target = User::factory()->create();

        // Profile editing was removed entirely — PATCH on this URI is 405
        // for everyone, viewers included.
        $this->actingAs($viewer)
            ->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'Hijacked'])
            ->assertStatus(405);
        $this->actingAs($viewer)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended'])
            ->assertForbidden();
        $this->actingAs($viewer)
            ->postJson("/api/v1/admin/users/{$target->id}/force-logout")
            ->assertForbidden();
        $this->actingAs($viewer)
            ->postJson('/api/v1/admin/approvals', [])
            ->assertForbidden();
        $this->actingAs($viewer)
            ->patchJson('/api/v1/admin/settings/app.name', ['value' => 'x'])
            ->assertForbidden();
    }
}
