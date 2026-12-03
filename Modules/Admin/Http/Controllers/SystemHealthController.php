<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SystemHealthController extends Controller
{
    /**
     * GET /admin/system/health — ops dashboard: scheduler heartbeat, queue
     * backlog, failed jobs (with per-job breakdown), disk usage. On shared
     * hosting a dead cron means OTPs, notifications and expiry sweeps all
     * stop silently — this is the early-warning surface.
     */
    public function show(): JsonResponse
    {
        $heartbeat = Cache::get('system.cron_heartbeat');
        $heartbeatAt = $heartbeat !== null ? Carbon::parse($heartbeat) : null;

        $cron = [
            'last_heartbeat_at' => $heartbeatAt?->toIso8601String(),
            'status' => $heartbeatAt === null ? 'never' : ($heartbeatAt->lt(now()->subMinutes(5)) ? 'stale' : 'ok'),
        ];

        $queue = ['driver' => config('queue.default')];
        if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
            $queue['pending'] = DB::table('jobs')->count();
        }

        $failedJobs = ['total' => 0, 'by_job' => [], 'recent' => []];
        if (Schema::hasTable('failed_jobs')) {
            $failedJobs['total'] = DB::table('failed_jobs')->count();
            $failedJobs['by_job'] = DB::table('failed_jobs')
                ->selectRaw("json_extract(payload, '$.displayName') as job, count(*) as failures")
                ->groupBy('job')
                ->orderByDesc('failures')
                ->limit(10)
                ->get()
                ->map(fn ($row) => ['job' => $row->job, 'failures' => (int) $row->failures])
                ->all();
            $failedJobs['recent'] = DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(10)
                ->get(['id', 'uuid', 'connection', 'queue', 'failed_at'])
                ->map(fn ($row) => [
                    'id' => $row->id,
                    'uuid' => $row->uuid,
                    'connection' => $row->connection,
                    'queue' => $row->queue,
                    'failed_at' => $row->failed_at,
                ])
                ->all();
        }

        $disk = [
            'storage_free_bytes' => @disk_free_space(storage_path()),
            'storage_total_bytes' => @disk_total_space(storage_path()),
        ];

        return response()->json([
            'data' => [
                'cron' => $cron,
                'queue' => $queue,
                'failed_jobs' => $failedJobs,
                'disk' => $disk,
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** List failed jobs with their exception summaries for triage. */
    public function failedJobs(Request $request): JsonResponse
    {
        abort_unless(Schema::hasTable('failed_jobs'), 404);

        $paginator = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->paginate(30)
            ->through(fn ($row) => [
                'id' => $row->id,
                'uuid' => $row->uuid,
                'connection' => $row->connection,
                'queue' => $row->queue,
                'job' => json_decode($row->payload, true)['displayName'] ?? null,
                'exception' => Str::limit((string) $row->exception, 500),
                'failed_at' => $row->failed_at,
            ]);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Retry one failed job — queue:retry keys on the uuid, not the row id. */
    public function retryFailedJob(int $id): JsonResponse
    {
        abort_unless(Schema::hasTable('failed_jobs'), 404);
        $uuid = DB::table('failed_jobs')->where('id', $id)->value('uuid');
        abort_if($uuid === null, 404);

        $exitCode = Artisan::call('queue:retry', ['id' => [$uuid]]);
        abort_unless($exitCode === 0, 422, 'queue:retry failed: '.trim(Artisan::output()));

        Audit::record('system.failed_job_retried', 'failed_jobs:'.$id, null, null);

        return response()->json(['data' => ['retried' => $id]]);
    }

    /** Delete one failed job record. */
    public function forgetFailedJob(int $id): JsonResponse
    {
        abort_unless(Schema::hasTable('failed_jobs'), 404);
        $deleted = DB::table('failed_jobs')->where('id', $id)->delete();
        abort_unless($deleted === 1, 404);

        Audit::record('system.failed_job_forgotten', 'failed_jobs:'.$id, null, null);

        return response()->json(null, 204);
    }
}
