<?php

namespace Tests\Feature\Logistics;

use App\Enums\UserRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;
use Tests\Feature\Orders\OrderTestCase;

class DriverDocumentApiTest extends OrderTestCase
{
    public function test_driver_uploads_document_as_pending(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/v1/driver/documents', [
                'type' => 'license',
                'file' => UploadedFile::fake()->create('license.pdf', 200, 'application/pdf'),
                'expires_at' => now()->addYear()->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'license')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.is_current', true);

        $document = DriverDocument::query()->where('driver_id', $driver->id)->sole();
        $this->assertSame('pending', $document->status);
        $this->assertNotNull($document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
    }

    public function test_reupload_same_type_supersedes_previous_document(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id]);

        foreach ([1, 2] as $i) {
            $this->actingAs($user)
                ->post('/api/v1/driver/documents', [
                    'type' => 'national_id',
                    'file' => UploadedFile::fake()->create("id{$i}.jpg", 100, 'image/jpeg'),
                ]);
        }

        $documents = DriverDocument::query()->where('driver_id', $driver->id)->orderBy('id')->get();
        $this->assertCount(2, $documents);
        $this->assertSame(0, (int) $documents[0]->is_current);
        $this->assertSame(1, (int) $documents[1]->is_current);
    }

    public function test_non_driver_cannot_upload(): void
    {
        Storage::fake('local');
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)
            ->postJson('/api/v1/driver/documents', [
                'type' => 'license',
                'file' => UploadedFile::fake()->create('license.pdf', 100, 'application/pdf'),
            ])
            ->assertForbidden();
    }

    public function test_driver_lists_and_deletes_own_pending_document(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id]);
        $document = DriverDocument::factory()->create([
            'driver_id' => $driver->id, 'status' => 'pending',
            'file_path' => 'driver-documents/test.pdf',
        ]);
        Storage::disk('local')->put('driver-documents/test.pdf', 'pdf-content');

        $this->actingAs($user)
            ->getJson('/api/v1/driver/documents')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($user)
            ->deleteJson("/api/v1/driver/documents/{$document->id}")
            ->assertOk();

        $this->assertSoftDeleted('driver_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing('driver-documents/test.pdf');
    }

    public function test_approved_document_cannot_be_deleted(): void
    {
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id]);
        $document = DriverDocument::factory()->create([
            'driver_id' => $driver->id, 'status' => 'approved',
        ]);

        $this->actingAs($user)
            ->deleteJson("/api/v1/driver/documents/{$document->id}")
            ->assertConflict();
    }
}
