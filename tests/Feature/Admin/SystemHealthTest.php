<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Illuminate\Support\Facades\DB;
use Tests\Jobs\FailingJob;

class SystemHealthTest extends AdminTestCase
{
    public function test_health_reports_cron_queue_and_failed_jobs(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'system.health');

        $this->actingAs($admin)->getJson('/api/v1/admin/system/health')
            ->assertOk()
            ->assertJsonStructure(['data' => ['cron', 'queue', 'failed_jobs', 'disk', 'checked_at']])
            ->assertJsonPath('data.cron.status', 'never');

        // Heartbeat command flips cron to ok.
        $this->artisan('system:heartbeat')->assertSuccessful();
        $this->actingAs($admin)->getJson('/api/v1/admin/system/health')
            ->assertOk()->assertJsonPath('data.cron.status', 'ok');

        // Staff role does not hold system.health.
        $staff = $this->userWithRole(UserRole::AdminStaff);
        $this->actingAs($staff)->getJson('/api/v1/admin/system/health')->assertForbidden();
    }

    public function test_failed_jobs_list_retry_and_forget(): void
    {
        config(['queue.default' => 'database']);
        $admin = $this->userWithPermission(UserRole::Admin, 'system.health');

        // Produce a real failed job.
        FailingJob::dispatch();
        $this->artisan('queue:work', ['--once' => true, '--tries' => 1, '--queue' => 'default'])->run();
        $this->assertSame(1, DB::table('failed_jobs')->count());

        $this->actingAs($admin)->getJson('/api/v1/admin/system/failed-jobs')
            ->assertOk()->assertJsonCount(1, 'data');

        $id = DB::table('failed_jobs')->value('id');

        // Retry re-queues the job and clears the failed record.
        $this->actingAs($admin)->postJson("/api/v1/admin/system/failed-jobs/{$id}/retry")
            ->assertOk()->assertJsonPath('data.retried', $id);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());

        // Forget removes the record.
        FailingJob::dispatch();
        $this->artisan('queue:work', ['--once' => true, '--tries' => 1, '--queue' => 'default'])->run();
        $newId = DB::table('failed_jobs')->value('id');
        $this->actingAs($admin)->deleteJson("/api/v1/admin/system/failed-jobs/{$newId}")
            ->assertNoContent();
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
