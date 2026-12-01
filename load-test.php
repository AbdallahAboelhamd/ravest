<?php

// Simple concurrent load test for the Ravest API (curl_multi).
// Usage: php load-test.php [total_requests] [concurrency]

$base = 'http://127.0.0.1:8899';
$total = (int) ($argv[1] ?? 600);
$concurrency = (int) ($argv[2] ?? 20);

$endpoints = [
    ['GET', '/api/v1/config', 15],
    ['GET', '/api/v1/faqs', 10],
    ['GET', '/api/v1/customer/categories', 10],
    ['GET', '/api/v1/customer/laundries?lat=24.7136&lng=46.6753&per_page=20', 45],
    ['GET', '/api/v1/customer/laundries?lat=21.4858&lng=39.1925&per_page=20', 20],
];

$weighted = [];
foreach ($endpoints as [$m, $p, $w]) {
    for ($i = 0; $i < $w; $i++) {
        $weighted[] = [$m, $p];
    }
}

$results = ['times' => [], 'codes' => [], 'errors' => 0];
$multi = curl_multi_init();
$handles = [];
$queue = [];
for ($i = 0; $i < $total; $i++) {
    $queue[] = $weighted[array_rand($weighted)];
}
$idx = 0;

$spawn = function () use (&$handles, &$queue, &$idx, $multi, $base, $concurrency) {
    while (count($handles) < $concurrency && $idx < count($queue)) {
        [$method, $path] = $queue[$idx++];
        $ch = curl_init($base.$path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[(int) $ch] = ['ch' => $ch, 'path' => $path, 'start' => microtime(true)];
    }
};

$spawn();
$running = null;
do {
    $status = curl_multi_exec($multi, $running);
    while ($info = curl_multi_info_read($multi)) {
        $id = (int) $info['handle'];
        $h = $handles[$id];
        $ms = (microtime(true) - $h['start']) * 1000;
        $results['times'][] = $ms;
        $code = (int) curl_getinfo($info['handle'], CURLINFO_RESPONSE_CODE);
        $results['codes'][$code] = ($results['codes'][$code] ?? 0) + 1;
        if ($info['result'] !== CURLE_OK) {
            $results['errors']++;
        }
        unset($handles[$id]);
        curl_multi_remove_handle($multi, $info['handle']);
        curl_close($info['handle']);
        $spawn();
    }
    if ($running) {
        curl_multi_select($multi, 1.0);
    }
} while ($running && $status === CURLM_OK);

curl_multi_close($multi);

sort($results['times']);
$n = count($results['times']);
$avg = array_sum($results['times']) / max($n, 1);
$p50 = $results['times'][(int) ($n * 0.50)];
$p95 = $results['times'][(int) ($n * 0.95)];
$p99 = $results['times'][(int) ($n * 0.99)];
$max = end($results['times']);

echo "=== LOAD TEST RESULTS ===\n";
echo "Requests: {$n} | Concurrency: {$concurrency}\n";
echo "HTTP codes: " . json_encode($results['codes']) . "\n";
echo "cURL errors: {$results['errors']}\n";
echo "Latency ms — avg: " . round($avg, 1) . " | p50: " . round($p50, 1) . " | p95: " . round($p95, 1) . " | p99: " . round($p99, 1) . " | max: " . round($max, 1) . "\n";
