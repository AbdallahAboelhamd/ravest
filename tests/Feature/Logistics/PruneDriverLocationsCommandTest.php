<?php

namespace Tests\Feature\Logistics;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Logistics\Models\DriverLocation;
use Tests\TestCase;

class PruneDriverLocationsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_deletes_only_locations_older_than_seven_days(): void
    {
        $stale = DriverLocation::factory()->create(['recorded_at' => now()->subDays(8)]);
        $recent = DriverLocation::factory()->create(['recorded_at' => now()->subDays(6)]);
        $fresh = DriverLocation::factory()->create(['recorded_at' => now()->subMinute()]);

        $this->artisan('logistics:prune-driver-locations')->assertSuccessful();

        $this->assertDatabaseMissing('driver_locations', ['id' => $stale->id]);
        $this->assertDatabaseHas('driver_locations', ['id' => $recent->id]);
        $this->assertDatabaseHas('driver_locations', ['id' => $fresh->id]);
    }

    public function test_the_command_succeeds_on_an_empty_table(): void
    {
        $this->assertDatabaseCount('driver_locations', 0);

        $this->artisan('logistics:prune-driver-locations')->assertSuccessful();
    }
}
