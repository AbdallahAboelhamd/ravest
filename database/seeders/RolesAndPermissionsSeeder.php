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
     * Only the admin role holds permissions — customer/driver/laundry
     * access is governed by ownership policies, not spatie permissions.
     */
    private const PERMISSIONS = [
        'orders.view', 'orders.cancel', 'orders.reassign', 'orders.refund',
        'laundries.view', 'laundries.approve', 'laundries.manage',
        'drivers.view', 'drivers.approve', 'drivers.manage',
        'users.view', 'users.manage', 'users.suspend',
        'zones.manage',
        'commissions.view', 'commissions.edit',
        'payouts.view', 'payouts.mark_paid',
        'payments.view', 'webhooks.replay',
        'complaints.view', 'complaints.manage',
        'support.manage',
        'settings.view', 'settings.edit',
        'reports.view',
        'audit.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $admin = Role::findOrCreate(UserRole::Admin->value, 'web');
        $admin->syncPermissions(self::PERMISSIONS);

        foreach ([UserRole::Customer, UserRole::Driver, UserRole::Laundry] as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        // Migrate users off retired roles (laundry_owner/laundry_staff -> laundry, admin_staff -> admin).
        $roleMap = ['laundry_owner' => 'laundry', 'laundry_staff' => 'laundry', 'admin_staff' => 'admin'];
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
