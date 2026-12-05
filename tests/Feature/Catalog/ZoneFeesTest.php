<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use Modules\Catalog\Models\ServiceZone;
use Tests\Feature\Admin\AdminTestCase;

class ZoneFeesTest extends AdminTestCase
{
    public function test_admin_can_update_delivery_fees(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'zones.manage');
        $zone = ServiceZone::factory()->create([
            'pickup_fee' => '5.00',
            'delivery_fee' => '5.00',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'pickup_fee' => '7.50',
                'delivery_fee' => '12.00',
            ])
            ->assertOk();

        $this->assertDatabaseHas('service_zones', [
            'id' => $zone->id,
            'pickup_fee' => 7.50,
            'delivery_fee' => 12.00,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delivery_fees.updated',
            'subject_type' => 'service_zone',
            'subject_id' => $zone->id,
        ]);
    }

    public function test_admin_can_update_only_delivery_fee(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'zones.manage');
        $zone = ServiceZone::factory()->create([
            'pickup_fee' => '5.00',
            'delivery_fee' => '5.00',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'delivery_fee' => '9.99',
            ])
            ->assertOk();

        $this->assertDatabaseHas('service_zones', [
            'id' => $zone->id,
            'delivery_fee' => 9.99,
        ]);
    }

    public function test_negative_fee_is_rejected(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'zones.manage');
        $zone = ServiceZone::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'delivery_fee' => '-1.00',
            ])
            ->assertUnprocessable();
    }

    public function test_more_than_two_decimals_is_rejected(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'zones.manage');
        $zone = ServiceZone::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'delivery_fee' => '5.555',
            ])
            ->assertUnprocessable();
    }

    public function test_without_zones_manage_is_forbidden(): void
    {
        $adminStaff = $this->userWithPermission(UserRole::AdminStaff, 'payouts.view');
        $zone = ServiceZone::factory()->create();

        $this->actingAs($adminStaff)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'delivery_fee' => '9.99',
            ])
            ->assertForbidden();
    }

    public function test_customer_cannot_update_zone_fees(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $zone = ServiceZone::factory()->create();

        $this->actingAs($customer)
            ->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
                'delivery_fee' => '9.99',
            ])
            ->assertForbidden();
    }

    public function test_update_fees_requires_auth(): void
    {
        $zone = ServiceZone::factory()->create();

        $this->patchJson("/api/v1/admin/zones/{$zone->id}/delivery-fees", [
            'delivery_fee' => '9.99',
        ])->assertUnauthorized();
    }
}
