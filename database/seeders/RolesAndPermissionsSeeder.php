<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permissions per docs/module-contracts.md §8.
     * guard_name = 'web' for all roles/permissions (Sanctum-compatible).
     * customer/driver/laundry access is governed by ownership policies,
     * not spatie permissions. admin_staff gets the routine-operations
     * subset; financial/destructive powers stay admin-only.
     */
    private const PERMISSIONS = [
        'orders.view', 'orders.cancel', 'orders.reassign', 'orders.refund', 'orders.force_transition',
        'laundries.view', 'laundries.approve', 'laundries.manage',
        'drivers.view', 'drivers.approve', 'drivers.manage',
        'users.view', 'users.manage', 'users.suspend', 'users.force_logout',
        'zones.manage',
        'commissions.view', 'commissions.edit',
        'payouts.view', 'payouts.mark_paid',
        'payments.view', 'webhooks.replay',
        'complaints.view', 'complaints.manage',
        'support.manage',
        'settings.view', 'settings.edit',
        'reports.view',
        'audit.view',
        'system.health',
        'content.manage',
        'data_requests.manage',
        'wallets.adjust',
        'approvals.decide',
        'broadcasts.manage',
    ];

    /**
     * Routine-operations subset for admin_staff — everything needed to run
     * the daily queues (orders, complaints, support, approvals, documents).
     * Excluded on purpose: settings.edit, users.manage, orders.refund,
     * payouts.mark_paid, webhooks.replay, zones.manage, commissions.edit,
     * drivers.manage, laundries.manage (status changes stay admin-only).
     */
    private const ADMIN_STAFF_PERMISSIONS = [
        'orders.view', 'orders.cancel', 'orders.reassign',
        'laundries.view', 'laundries.approve',
        'drivers.view', 'drivers.approve',
        'users.view', 'users.suspend',
        'commissions.view',
        'payouts.view',
        'payments.view',
        'complaints.view', 'complaints.manage',
        'support.manage',
        'settings.view',
        'reports.view',
        'audit.view',
    ];

    /**
     * Read-only oversight role: see users, drivers, laundries, orders,
     * payments and reports — but no manage/approve/edit permission at all.
     */
    private const VIEWER_PERMISSIONS = [
        'orders.view',
        'laundries.view',
        'drivers.view',
        'users.view',
        'commissions.view',
        'payouts.view',
        'payments.view',
        'complaints.view',
        'settings.view',
        'reports.view',
        'audit.view',
        'system.health',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $admin = Role::findOrCreate(UserRole::Admin->value, 'web');
        $admin->syncPermissions(self::PERMISSIONS);

        $adminStaff = Role::findOrCreate(UserRole::AdminStaff->value, 'web');
        $adminStaff->syncPermissions(self::ADMIN_STAFF_PERMISSIONS);

        $viewer = Role::findOrCreate(UserRole::AdminViewer->value, 'web');
        $viewer->syncPermissions(self::VIEWER_PERMISSIONS);

        foreach ([UserRole::Customer, UserRole::Driver, UserRole::Laundry] as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        // Migrate users off retired roles (laundry_owner/laundry_staff -> laundry).
        $roleMap = ['laundry_owner' => 'laundry', 'laundry_staff' => 'laundry'];
        foreach ($roleMap as $old => $new) {
            $oldRole = Role::where('name', $old)->where('guard_name', 'web')->first();
            $newRole = Role::where('name', $new)->where('guard_name', 'web')->first();
            if ($oldRole === null || $newRole === null) {
                continue;
            }
            $oldRole->users()->syncWithoutDetaching([$newRole->id]);
            $oldRole->users()->detach($oldRole->id);
        }

        // Remove roles retired by the 4-role model.
        $valid = array_map(fn (UserRole $role): string => $role->value, UserRole::cases());
        Role::where('guard_name', 'web')->whereNotIn('name', $valid)->delete();
    }
}
