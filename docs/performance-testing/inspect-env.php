<?php

// READ-ONLY environment inspection for performance testing.
// Does NOT modify any data or config. Safe to run at any time.
// Usage: php performance-testing/inspect-env.php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

$out = [];

$out['laravel'] = app()->version();
$out['php'] = PHP_VERSION;
$out['app_env'] = config('app.env');
$out['app_debug'] = config('app.debug') ? 'true' : 'false';
$out['db_default'] = config('database.default');

try {
    $pdo = DB::connection()->getPdo();
    $out['db_driver'] = DB::connection()->getDriverName();
    $out['db_server_version'] = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    $max = DB::selectOne("SHOW VARIABLES LIKE 'max_connections'");
    $out['db_max_connections'] = $max->Value ?? null;
    $threads = DB::selectOne("SHOW STATUS LIKE 'Threads_connected'");
    $out['db_threads_connected'] = $threads->Value ?? null;
    $out['db_tables'] = count(DB::select('SHOW TABLES'));
    $out['db_database_size_mb'] = round(
        (float) (DB::selectOne('SELECT SUM(data_length + index_length) s FROM information_schema.tables WHERE table_schema = DATABASE()')->s ?? 0) / 1048576,
        2
    );
} catch (Throwable $e) {
    $out['db_error'] = $e->getMessage();
}

try {
    $out['redis_ping'] = Redis::connection()->ping() ? 'PONG' : 'FAIL';
    $info = Redis::connection()->info();
    $out['redis_version'] = $info['redis_version'] ?? null;
    $out['redis_used_memory_human'] = $info['used_memory_human'] ?? null;
    $out['redis_connected_clients'] = $info['connected_clients'] ?? null;
} catch (Throwable $e) {
    $out['redis_error'] = $e->getMessage();
}

$out['queue_connection'] = config('queue.default');
$out['cache_store'] = config('cache.default');
$out['session_driver'] = config('session.driver');
$out['opcache_enabled'] = function_exists('opcache_get_status') && @opcache_get_status() !== false ? 'true' : 'false';

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
