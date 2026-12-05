<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Address;
use Modules\Admin\Models\Broadcast;
use Modules\Catalog\Models\ServiceZone;
use Modules\Notifications\Models\Notification;

class BroadcastTest extends AdminTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title_ar' => 'عرض خاص', 'title_en' => 'Special offer',
            'body_ar' => 'خصم 20٪', 'body_en' => '20% off',
            'audience' => 'customer',
        ], $overrides);
    }

    public function test_admin_can_create_and_send_broadcast_to_customers(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'broadcasts.manage');
        $customer = $this->userWithRole(UserRole::Customer);
        $driver = $this->userWithRole(UserRole::Driver);
        $suspended = $this->userWithRole(UserRole::Customer);
        $suspended->update(['status' => 'suspended']);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/broadcasts', $this->payload())
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        // Nothing sent while draft.
        $this->assertSame(0, Notification::count());

        $this->actingAs($admin)->postJson("/api/v1/admin/broadcasts/{$id}/send")
            ->assertOk();

        // Sync queue: the job already ran — only the active customer got it.
        $this->assertSame(1, Notification::count());
        $this->assertSame($customer->id, Notification::first()->user_id);
        $this->assertSame('broadcast', Notification::first()->type);

        $broadcast = Broadcast::findOrFail($id);
        $this->assertSame('sent', $broadcast->status);
        $this->assertSame(1, $broadcast->sent_count);
        $this->assertNotNull($broadcast->sent_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'broadcast.sent', 'subject_id' => $id]);
    }

    public function test_zone_id_limits_customer_recipients(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'broadcasts.manage');
        $zone = ServiceZone::factory()->create();
        $otherZone = ServiceZone::factory()->create();

        $inZone = $this->userWithRole(UserRole::Customer);
        Address::query()->create([
            'user_id' => $inZone->id, 'label' => 'home', 'line1' => 'x',
            'city' => 'Riyadh', 'district' => 'd', 'lat' => '24.7', 'lng' => '46.6', 'service_zone_id' => $zone->id,
        ]);
        $outOfZone = $this->userWithRole(UserRole::Customer);
        Address::query()->create([
            'user_id' => $outOfZone->id, 'label' => 'home', 'line1' => 'x',
            'city' => 'Riyadh', 'district' => 'd', 'lat' => '24.7', 'lng' => '46.6', 'service_zone_id' => $otherZone->id,
        ]);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/broadcasts',
            $this->payload(['zone_id' => $zone->id]))->assertCreated()->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/broadcasts/{$id}/send")->assertOk();

        $this->assertSame(1, Notification::count());
        $this->assertSame($inZone->id, Notification::first()->user_id);
        $this->assertSame(1, Broadcast::findOrFail($id)->sent_count);
    }

    public function test_driver_audience_reaches_drivers_only(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'broadcasts.manage');
        $driver = $this->userWithRole(UserRole::Driver);
        $this->userWithRole(UserRole::Customer);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/broadcasts',
            $this->payload(['audience' => 'driver']))->assertCreated()->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/broadcasts/{$id}/send")->assertOk();

        $this->assertSame(1, Notification::count());
        $this->assertSame($driver->id, Notification::first()->user_id);
    }

    public function test_sent_broadcast_cannot_be_resent_or_deleted(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'broadcasts.manage');
        $this->userWithRole(UserRole::Customer);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/broadcasts', $this->payload())
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/broadcasts/{$id}/send")->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/broadcasts/{$id}/send")->assertStatus(409);
        $this->deleteJson("/api/v1/admin/broadcasts/{$id}")->assertStatus(409);
    }

    public function test_requires_permission_and_valid_audience(): void
    {
        $staff = $this->userWithRole(UserRole::AdminStaff);
        $this->actingAs($staff)->getJson('/api/v1/admin/broadcasts')->assertForbidden();

        $admin = $this->userWithPermission(UserRole::Admin, 'broadcasts.manage');
        $this->actingAs($admin)->postJson('/api/v1/admin/broadcasts',
            $this->payload(['audience' => 'everyone']))->assertUnprocessable();
    }
}
