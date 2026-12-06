<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\LaundryDocument;

class LaundryDocumentAdminApiTest extends AdminTestCase
{
    private function pendingDocument(array $attrs = []): LaundryDocument
    {
        $laundry = LaundryFactory::new()->create();

        return LaundryDocument::query()->create(array_merge([
            'laundry_id' => $laundry->id,
            'type' => 'commercial_license',
            'file_path' => 'laundry-documents/x.jpg',
            'status' => 'pending',
        ], $attrs));
    }

    public function test_admin_lists_laundry_documents(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.view');
        $document = $this->pendingDocument();

        $this->actingAs($admin)
            ->getJson("/api/v1/admin/laundries/{$document->laundry_id}/documents")
            ->assertOk()
            ->assertJsonPath('data.0.id', $document->id)
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_admin_approves_and_rejects_documents_with_audit(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.approve');
        $approved = $this->pendingDocument();
        $rejected = $this->pendingDocument();

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/laundry-documents/{$approved->id}/approve")
            ->assertOk();

        $approved->refresh();
        $this->assertSame('approved', $approved->status);
        $this->assertSame($admin->id, $approved->reviewed_by);
        $this->assertNotNull($approved->reviewed_at);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/laundry-documents/{$rejected->id}/reject", ['reason' => 'Expired license'])
            ->assertOk();

        $rejected->refresh();
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Expired license', $rejected->rejection_reason);

        $this->assertDatabaseHas('audit_logs', ['action' => 'laundry_document.approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'laundry_document.rejected']);
    }

    public function test_reject_requires_a_reason(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.approve');
        $document = $this->pendingDocument();

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/laundry-documents/{$document->id}/reject")
            ->assertUnprocessable();

        $this->assertSame('pending', $document->fresh()->status);
    }

    public function test_reviewing_a_non_pending_document_conflicts(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.approve');
        $document = $this->pendingDocument(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/laundry-documents/{$document->id}/approve")
            ->assertConflict();
    }

    public function test_admin_can_download_document_file(): void
    {
        Storage::fake('local');
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.view');
        $document = $this->pendingDocument(['file_path' => 'laundry-documents/license.jpg']);
        Storage::disk('local')->put('laundry-documents/license.jpg', 'img-bytes');

        $response = $this->actingAs($admin)
            ->get("/api/v1/admin/laundry-documents/{$document->id}/file");

        $response->assertOk();
        $this->assertSame('img-bytes', $response->streamedContent() ?? file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $document = $this->pendingDocument();

        $this->actingAs($customer)
            ->postJson("/api/v1/admin/laundry-documents/{$document->id}/approve")
            ->assertForbidden();

        $this->actingAs($customer)
            ->getJson("/api/v1/admin/laundries/{$document->laundry_id}/documents")
            ->assertForbidden();
    }
}
