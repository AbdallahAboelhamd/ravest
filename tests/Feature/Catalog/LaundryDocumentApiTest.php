<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\LaundryDocument;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): array
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate(UserRole::Laundry->value, 'web'));
        $laundry = LaundryFactory::new()->create(['owner_id' => $user->id]);

        return [$user, $laundry];
    }

    public function test_owner_can_upload_list_and_delete_commercial_license(): void
    {
        [$owner, $laundry] = $this->owner();

        $response = $this->actingAs($owner)->post('/api/v1/laundry/documents', [
            'file' => UploadedFile::fake()->image('license-front.jpg'),
            'file_back' => UploadedFile::fake()->image('license-back.jpg'),
            'document_number' => 'CR-100',
            'issued_at' => '2025-01-01',
            'expires_at' => '2030-01-01',
        ])->assertCreated();

        $id = $response->json('data.id');
        $this->assertDatabaseHas('laundry_documents', [
            'id' => $id, 'laundry_id' => $laundry->id, 'type' => 'commercial_license',
            'document_number' => 'CR-100', 'status' => 'pending',
        ]);

        $this->actingAs($owner)->getJson('/api/v1/laundry/documents')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($owner)->deleteJson("/api/v1/laundry/documents/{$id}")->assertOk();
        $this->assertSoftDeleted('laundry_documents', ['id' => $id]);
    }

    public function test_cross_tenant_is_forbidden(): void
    {
        [$ownerA] = $this->owner();
        [, $laundryB] = $this->owner();
        $doc = LaundryDocument::query()->create([
            'laundry_id' => $laundryB->id, 'type' => 'commercial_license',
            'file_path' => 'x.jpg', 'status' => 'pending',
        ]);

        // store always targets the caller's own laundry — no laundry_id param —
        // so cross-tenant upload is not applicable; only destroy is checked.
        // destroy returns 404 for another laundry's document (no existence leak)
        $this->actingAs($ownerA)->deleteJson("/api/v1/laundry/documents/{$doc->id}")->assertNotFound();
    }

    public function test_file_is_required(): void
    {
        [$owner] = $this->owner();

        $this->actingAs($owner)->postJson('/api/v1/laundry/documents', [])
            ->assertUnprocessable();
    }
}
