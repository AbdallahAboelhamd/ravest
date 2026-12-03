<?php

namespace Tests\Feature\Logistics;

use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;
use Modules\Notifications\Models\Notification;
use Tests\TestCase;

class DriverDocExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
    }

    public function test_warns_before_expiry_and_dedupes_same_day(): void
    {
        $driver = Driver::factory()->create();
        DriverDocument::factory()->create([
            'driver_id' => $driver->id,
            'status' => 'approved',
            'expires_at' => now()->addDays(5),
        ]);

        $this->artisan('logistics:driver-doc-expiry')->assertSuccessful();

        $this->assertSame(1, Notification::query()->where('type', 'driver_document_expiring')->count());
        $this->assertSame((int) $driver->user_id, Notification::query()->first()->user_id);

        // Second run same day → no duplicate.
        $this->artisan('logistics:driver-doc-expiry')->assertSuccessful();
        $this->assertSame(1, Notification::query()->count());
    }

    public function test_expired_document_sends_expired_alert(): void
    {
        $driver = Driver::factory()->create();
        DriverDocument::factory()->create([
            'driver_id' => $driver->id,
            'status' => 'approved',
            'expires_at' => now()->subDay(),
        ]);
        // Pending/rejected docs and far-future docs are ignored.
        DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'pending', 'type' => 'national_id', 'expires_at' => now()->addDay()]);
        DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'approved', 'type' => 'insurance', 'expires_at' => now()->addDays(60)]);

        $this->artisan('logistics:driver-doc-expiry')->assertSuccessful();

        $notifications = Notification::query()->get();
        $this->assertSame(1, $notifications->count());
        $this->assertSame('driver_document_expired', $notifications->first()->type);
    }

    public function test_documents_without_expiry_are_ignored(): void
    {
        $driver = Driver::factory()->create();
        DriverDocument::factory()->create(['driver_id' => $driver->id, 'status' => 'approved', 'expires_at' => null]);

        $this->artisan('logistics:driver-doc-expiry')->assertSuccessful();

        $this->assertSame(0, Notification::query()->count());
    }
}
