<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\DataRequest;
use Modules\Orders\Models\Order;

class DataRequestTest extends AdminTestCase
{
    public function test_export_request_generates_json_and_downloads(): void
    {
        Storage::fake('local');
        $admin = $this->userWithPermission(UserRole::Admin, 'data_requests.manage');
        $target = $this->userWithRole(UserRole::Customer);
        Order::factory()->create(['customer_id' => $target->id]);

        $created = $this->actingAs($admin)->postJson('/api/v1/admin/data-requests', [
            'user_id' => $target->id, 'type' => 'export', 'note' => 'User asked by email',
        ])->assertCreated()->assertJsonPath('data.type', 'export');

        $id = $created->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/data-requests/{$id}/complete", ['reason' => 'Verified identity'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $request = DataRequest::findOrFail($id);
        $this->assertNotNull($request->export_path);
        Storage::disk('local')->assertExists($request->export_path);

        $this->actingAs($admin)->get("/api/v1/admin/data-requests/{$id}/download")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_request.completed', 'subject_id' => $id]);
    }

    public function test_delete_request_anonymizes_pii_but_keeps_orders(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'data_requests.manage');
        $target = $this->userWithRole(UserRole::Customer);
        $target->update(['phone' => '+201001234567', 'avatar' => 'avatars/x.jpg']);
        $order = Order::factory()->create(['customer_id' => $target->id]);

        $created = $this->actingAs($admin)->postJson('/api/v1/admin/data-requests', [
            'user_id' => $target->id, 'type' => 'delete',
        ])->assertCreated();

        $this->actingAs($admin)->postJson("/api/v1/admin/data-requests/{$created->json('data.id')}/complete", ['reason' => 'GDPR request'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $target->refresh();
        $this->assertSame('Deleted User', $target->name);
        $this->assertSame("deleted-{$target->id}@deleted.invalid", $target->email);
        $this->assertNull($target->phone);
        $this->assertNull($target->avatar);
        $this->assertSame('suspended', $target->status);

        // Financial history preserved.
        $this->assertNotNull(Order::find($order->id));
        $this->assertSame($target->id, $order->fresh()->customer_id);
    }

    public function test_reject_requires_reason_and_pending_state(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'data_requests.manage');
        $target = $this->userWithRole(UserRole::Customer);
        $created = $this->actingAs($admin)->postJson('/api/v1/admin/data-requests', [
            'user_id' => $target->id, 'type' => 'export',
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/data-requests/{$id}/reject")
            ->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/v1/admin/data-requests/{$id}/reject", ['reason' => 'Cannot verify identity'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        // Second resolution attempt conflicts.
        $this->actingAs($admin)->postJson("/api/v1/admin/data-requests/{$id}/complete", ['reason' => 'x'])
            ->assertConflict();
    }

    public function test_requires_permission(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $target = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)->getJson('/api/v1/admin/data-requests')->assertForbidden();
        $this->actingAs($customer)->postJson('/api/v1/admin/data-requests', [
            'user_id' => $target->id, 'type' => 'export',
        ])->assertForbidden();
    }
}
