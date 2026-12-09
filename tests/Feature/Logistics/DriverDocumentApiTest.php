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

    public function test_driver_onboards_with_pending_status(): void
    {
        $user = $this->userWithRole(UserRole::Driver);

        $this->actingAs($user)
            ->postJson('/api/v1/driver/onboard', ['vehicle_type' => 'car', 'plate_number' => 'ABC-1234'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.vehicle_type', 'car');

        $this->assertDatabaseHas('drivers', [
            'user_id' => $user->id, 'vehicle_type' => 'car', 'status' => 'pending', 'availability' => 'offline',
        ]);
    }

    public function test_driver_can_update_own_vehicle_profile(): void
    {
        $user = $this->userWithRole(UserRole::Driver);
        $driver = Driver::factory()->create(['user_id' => $user->id, 'vehicle_type' => 'car', 'plate_number' => 'OLD-1']);

        $this->actingAs($user)
            ->patchJson('/api/v1/driver/profile', ['vehicle_type' => 'van', 'plate_number' => 'NEW-99'])
            ->assertOk()
            ->assertJsonPath('data.vehicle_type', 'van')
            ->assertJsonPath('data.plate_number', 'NEW-99');

        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'vehicle_type' => 'van', 'plate_number' => 'NEW-99']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'driver.profile_updated', 'subject_id' => $driver->id]);
    }

    public function test_driver_profile_update_is_role_scoped_and_validated(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)
            ->patchJson('/api/v1/driver/profile', ['vehicle_type' => 'car'])
            ->assertForbidden();

        $user = $this->userWithRole(UserRole::Driver);
        Driver::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)
            ->patchJson('/api/v1/driver/profile', ['vehicle_type' => 'spaceship'])
            ->assertUnprocessable();
    }

    public function test_driver_onboard_is_idempotent_guarded_and_role_scoped(): void
    {
        $user = $this->userWithRole(UserRole::Driver);
        Driver::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/v1/driver/onboard', ['vehicle_type' => 'van'])
            ->assertConflict();
        $this->assertSame(1, Driver::query()->where('user_id', $user->id)->count());

        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)
            ->postJson('/api/v1/driver/onboard', ['vehicle_type' => 'car'])
            ->assertForbidden();
    }
}
