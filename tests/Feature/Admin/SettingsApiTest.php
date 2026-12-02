<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Support\Settings;

class SettingsApiTest extends AdminTestCase
{
    public function test_public_config_exposes_only_is_public_settings(): void
    {
        $response = $this->getJson('/api/v1/config')->assertOk();

        $keys = array_keys($response->json('data'));

        $this->assertContains('platform.fee', $keys, 'platform.fee is is_public=true');
        $this->assertNotContains('driver.offer_expiry_minutes', $keys, 'internal driver settings must never leak');
        $this->assertNotContains('payout.hold_hours', $keys);
    }

    public function test_settings_listing_requires_the_settings_view_permission(): void
    {
        $this->getJson('/api/v1/admin/settings')->assertUnauthorized();

        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/settings')->assertForbidden();

        // Admin staff may look but not touch.
        $this->actingAs($this->userWithRole(UserRole::Admin))
            ->getJson('/api/v1/admin/settings')
            ->assertOk();
    }

    public function test_super_admin_can_edit_platform_fee_and_offer_expiry(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 4])
            ->assertOk()
            ->assertJsonPath('data.value', 4);

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/driver.offer_expiry_minutes', ['value' => 7])
            ->assertOk()
            ->assertJsonPath('data.value', 7);

        // Cache invalidated: the accessor sees the new values immediately.
        $this->assertSame(4, Settings::int('platform.fee'));
        $this->assertSame(7, Settings::int('driver.offer_expiry_minutes'));
    }

    public function test_setting_edits_are_audited(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 4])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.updated',
            'subject_type' => 'setting',
        ]);

        $log = AuditLog::where('action', 'settings.updated')->sole();
        $this->assertSame(3, $log->old_value['value']);
        $this->assertSame(4, $log->new_value['value']);
        $this->assertSame($admin->id, $log->actor_user_id);
    }

    public function test_non_admin_cannot_change_values(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 99])
            ->assertForbidden();

        $this->assertSame(3, Settings::int('platform.fee'));
    }

    public function test_out_of_bounds_and_unknown_values_are_rejected(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);

        // platform.fee max = 1000.
        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 5000])
            ->assertUnprocessable();

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/platform.fee', ['value' => 'abc'])
            ->assertUnprocessable();

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings/not.a.key', ['value' => 1])
            ->assertNotFound();

        $this->assertSame(3, Settings::int('platform.fee'));
    }
}
