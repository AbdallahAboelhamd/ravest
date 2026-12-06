<?php

namespace Tests\Feature\Logistics;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Logistics\Models\Driver;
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

    public function test_the_command_deletes_across_multiple_chunks(): void
    {
        $driver = Driver::factory()->create();
        $stale = now()->subDays(8);
        $recent = now()->subDays(6);

        // 1005 stale rows force more than one 1000-row chunk; bulk insert keeps
        // the test fast (the factory would also create a driver per row).
        $rows = [];
        for ($i = 0; $i < 1005; $i++) {
            $rows[] = ['driver_id' => $driver->id, 'lat' => 30.0, 'lng' => 31.0, 'recorded_at' => $stale];
            $rows[] = ['driver_id' => $driver->id, 'lat' => 30.0, 'lng' => 31.0, 'recorded_at' => $recent];
            if (count($rows) === 500) {
                DB::table('driver_locations')->insert($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('driver_locations')->insert($rows);
        }
        $this->assertSame(2010, DB::table('driver_locations')->count());

        $this->artisan('logistics:prune-driver-locations')->assertSuccessful();

        $this->assertSame(0, DB::table('driver_locations')->where('recorded_at', '<', now()->subDays(7))->count());
        $this->assertSame(1005, DB::table('driver_locations')->count());
    }

    public function test_the_command_succeeds_on_an_empty_table(): void
    {
        $this->assertDatabaseCount('driver_locations', 0);

        $this->artisan('logistics:prune-driver-locations')->assertSuccessful();
    }
}
