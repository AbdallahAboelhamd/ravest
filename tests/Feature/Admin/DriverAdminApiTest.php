<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Enums\DriverStatus;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverDocument;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Orders\Models\Order;

class DriverAdminApiTest extends AdminTestCase
{
    public function test_admin_lists_drivers_with_documents(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.view');
        $driver = Driver::factory()->create();
        DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('data.0.id', $driver->id)
            ->assertJsonPath('data.0.documents.0.status', 'pending');
    }

    public function test_admin_approves_and_rejects_documents_with_audit(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.approve');
        $driver = Driver::factory()->create();
        $doc1 = DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'pending', 'type' => 'license']);
        $doc2 = DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'pending', 'type' => 'insurance']);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/driver-documents/{$doc1->id}/approve")
            ->assertOk();

        $doc1->refresh();
        $this->assertSame('approved', $doc1->status);
        $this->assertSame($admin->id, $doc1->reviewed_by);
        $this->assertNotNull($doc1->reviewed_at);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/driver-documents/{$doc2->id}/reject", ['reason' => 'Blurry scan'])
            ->assertOk();

        $this->assertSame('rejected', $doc2->fresh()->status);
        $this->assertSame('Blurry scan', $doc2->fresh()->rejection_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'driver_document.approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'driver_document.rejected']);
    }

    public function test_reviewing_non_pending_document_conflicts(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.approve');
        $document = DriverDocument::factory()->create(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/driver-documents/{$document->id}/approve")
            ->assertConflict();
    }

    public function test_admin_updates_driver_status(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.manage');
        $driver = Driver::factory()->create(['status' => DriverStatus::Pending]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/drivers/{$driver->id}/status", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(DriverStatus::Approved, $driver->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'driver.status_changed']);
    }

    public function test_suspending_driver_freezes_user_account_and_reactivating_restores_it(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.manage');
        $driver = Driver::factory()->create(['status' => DriverStatus::Approved]);
        $driver->user->update(['status' => 'active']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/drivers/{$driver->id}/status", ['status' => 'suspended'])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/drivers/{$driver->id}/status", ['status' => 'suspended', 'reason' => 'Accident reports'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertSame('suspended', $driver->user->fresh()->status);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/drivers/{$driver->id}/status", ['status' => 'approved'])
            ->assertOk();

        $this->assertSame('active', $driver->user->fresh()->status);
    }

    public function test_admin_can_download_document_file(): void
    {
        Storage::fake('local');
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.view');
        $document = DriverDocument::factory()->create(['file_path' => 'driver-documents/x.pdf']);
        Storage::disk('local')->put('driver-documents/x.pdf', 'pdf-bytes');

        $response = $this->actingAs($admin)
            ->get("/api/v1/admin/driver-documents/{$document->id}/file");

        $response->assertOk();
        $this->assertSame('pdf-bytes', $response->streamedContent() ?? file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_admin_lists_driver_locations_for_live_map(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.view');
        $driver = Driver::factory()->create([
            'availability' => 'online',
            'last_lat' => '30.0444',
            'last_lng' => '31.2357',
            'last_seen_at' => now(),
        ]);
        Driver::factory()->create(['last_lat' => null, 'last_lng' => null]);
        // Online but busy — excluded from the dispatchable-drivers map.
        DriverAssignment::factory()->create([
            'driver_id' => Driver::factory()->create([
                'availability' => 'online', 'last_lat' => '30.1', 'last_lng' => '31.1', 'last_seen_at' => now(),
            ])->id,
            'leg' => 'pickup', 'status' => 'en_route', 'is_active' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/drivers/locations')
            ->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $driver->id)
            ->assertJsonPath('data.0.lat', '30.0444000')
            ->assertJsonPath('data.0.stale', false);
    }

    public function test_admin_forces_driver_offline_with_reason_and_audit(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.manage');
        $driver = Driver::factory()->create(['availability' => 'online']);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/force-offline")
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/force-offline", ['reason' => 'Abusive behaviour'])
            ->assertOk()
            ->assertJsonPath('data.availability', 'offline');

        $this->assertSame('offline', $driver->fresh()->availability);
        $this->assertDatabaseHas('audit_logs', ['action' => 'driver.forced_offline']);
    }

    public function test_admin_views_driver_performance_report(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'drivers.view');
        $driver = Driver::factory()->create(['rating_avg' => '4.50', 'rating_count' => 10]);
        $order = Order::factory()->create(['estimated_ready_at' => now()->addHour()]);

        DriverJobOffer::factory()->create(['driver_id' => $driver->id, 'order_id' => $order->id, 'status' => 'accepted']);
        DriverJobOffer::factory()->create(['driver_id' => $driver->id, 'order_id' => Order::factory(), 'status' => 'accepted']);
        DriverJobOffer::factory()->create(['driver_id' => $driver->id, 'order_id' => Order::factory(), 'status' => 'rejected']);
        DriverAssignment::factory()->create([
            'driver_id' => $driver->id, 'order_id' => $order->id,
            'status' => 'completed', 'completed_at' => now(), 'trip_fee_snapshot' => '12.50',
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/admin/drivers/{$driver->id}/performance?days=30")
            ->assertOk();

        $response->assertJsonPath('data.offers.total', 3)
            ->assertJsonPath('data.offers.accepted', 2)
            ->assertJsonPath('data.offers.acceptance_rate', 66.7)
            ->assertJsonPath('data.assignments.completed', 1)
            ->assertJsonPath('data.earnings.total_trip_fees', '12.50')
            ->assertJsonPath('data.rating.avg', '4.50');
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        Driver::factory()->create();

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/drivers')
            ->assertForbidden();
    }
}
