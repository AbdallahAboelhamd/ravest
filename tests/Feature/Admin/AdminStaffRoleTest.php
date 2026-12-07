<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Modules\Orders\Models\Order;

class AdminStaffRoleTest extends AdminTestCase
{
    public function test_admin_staff_gets_routine_subset_of_permissions(): void
    {
        $staff = $this->userWithRole(UserRole::AdminStaff);

        // Allowed: view orders, cancel orders, view complaints, manage support.
        $this->assertTrue($staff->hasPermissionTo('orders.view'));
        $this->assertTrue($staff->hasPermissionTo('orders.cancel'));
        $this->assertTrue($staff->hasPermissionTo('complaints.manage'));
        $this->assertTrue($staff->hasPermissionTo('support.manage'));
        $this->assertTrue($staff->hasPermissionTo('payments.view'));

        // Denied: financial/destructive powers stay admin-only.
        $this->assertFalse($staff->hasPermissionTo('orders.refund'));
        $this->assertFalse($staff->hasPermissionTo('settings.edit'));
        $this->assertFalse($staff->hasPermissionTo('users.manage'));
        $this->assertFalse($staff->hasPermissionTo('payouts.mark_paid'));
        $this->assertFalse($staff->hasPermissionTo('webhooks.replay'));
        $this->assertFalse($staff->hasPermissionTo('zones.manage'));
    }

    public function test_admin_staff_can_view_and_cancel_orders(): void
    {
        $staff = $this->userWithRole(UserRole::AdminStaff);
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingLaundryAccept]);

        $this->actingAs($staff)->getJson('/api/v1/admin/orders')->assertOk();

        $this->actingAs($staff)->postJson("/api/v1/admin/orders/{$order->id}/cancel", [
            'reason' => 'staff handling complaint',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_admin_staff_cannot_refund_edit_settings_or_manage_users(): void
    {
        $staff = $this->userWithRole(UserRole::AdminStaff);
        $order = Order::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($staff)->postJson("/api/v1/admin/orders/{$order->id}/refund", ['reason' => 'other'])
            ->assertForbidden();
        $this->actingAs($staff)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 5])
            ->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/admin/users/{$user->id}")
            ->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/admin/zones', [
            'city' => 'Riyadh', 'district' => 'Olaya',
        ])->assertForbidden();
    }

    public function test_admin_staff_cannot_suspend_an_admin_or_themselves(): void
    {
        $staff = $this->userWithPermission(UserRole::AdminStaff, 'users.suspend');
        $admin = $this->userWithRole(UserRole::Admin);

        $this->actingAs($staff)->patchJson("/api/v1/admin/users/{$admin->id}/status", [
            'status' => 'suspended', 'reason' => 'test',
        ])->assertForbidden();

        $this->actingAs($staff)->patchJson("/api/v1/admin/users/{$staff->id}/status", [
            'status' => 'suspended', 'reason' => 'test',
        ])->assertForbidden();

        $this->assertSame('active', $admin->fresh()->status);
    }

    public function test_admin_can_suspend_admin_staff(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $staff = $this->userWithRole(UserRole::AdminStaff);

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$staff->id}/status", [
            'status' => 'suspended', 'reason' => 'test',
        ])->assertOk();

        $this->assertSame('suspended', $staff->fresh()->status);
    }
}
