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
     */
    private const PERMISSIONS = [
        'orders.view', 'orders.cancel', 'orders.reassign', 'orders.refund',
        'laundries.view', 'laundries.approve', 'laundries.manage',
        'drivers.view', 'drivers.approve', 'drivers.manage',
        'users.view', 'users.manage', 'users.suspend',
        'zones.manage',
        'commissions.view', 'commissions.edit',
        'payouts.view', 'payouts.mark_paid',
        'complaints.view', 'complaints.manage',
        'support.manage',
        'settings.view', 'settings.edit',
        'reports.view',
        'audit.view',
    ];

    /** admin_staff gets a scoped subset — full list per contracts can be tuned later. */
    private const ADMIN_STAFF_PERMISSIONS = [
        'orders.view', 'orders.reassign', 'orders.refund',
        'laundries.view', 'drivers.view', 'users.view',
        'payouts.view', 'payouts.mark_paid',
        'commissions.view', 'commissions.edit',
        'complaints.view', 'complaints.manage',
        'support.manage', 'settings.view', 'reports.view', 'audit.view',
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

        foreach ([
            UserRole::Customer,
            UserRole::Driver,
            UserRole::LaundryOwner,
            UserRole::LaundryStaff,
        ] as $role) {
            Role::findOrCreate($role->value, 'web');
        }
    }
}
