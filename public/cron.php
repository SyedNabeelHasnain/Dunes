<?php

/**
 * Dunes Discovery Tourism - Cron Runner
 *
 * Supports execution via:
 * 1. Hostinger "PHP" mode: domains/dunesdiscoverytourism.com/public_html/cron.php
 * 2. Hostinger "Custom" mode: php /home/u410503041/domains/dunesdiscoverytourism.com/public_html/cron.php
 * 3. HTTP / Webhook: /cron.php with the configured bearer token
 */

$isCli = (php_sapi_name() === 'cli');

// Locate core Laravel application root first so .env / config/services.php values apply before token checks.
$coreBase = file_exists(__DIR__ . '/../dunes-laravel/bootstrap/app.php')
    ? __DIR__ . '/../dunes-laravel'
    : __DIR__ . '/..';

if (!file_exists($coreBase . '/bootstrap/app.php')) {
    if (!$isCli) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Application bootstrap unavailable.']);
        exit(1);
    }
    fwrite(STDERR, "Error: Unable to locate Laravel core bootstrap in {$coreBase}.\n");
    exit(1);
}

require $coreBase . '/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require_once $coreBase . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (!$isCli) {
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');

    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $bearerToken = (stripos($authHeader, 'Bearer ') === 0) ? trim(substr($authHeader, 7)) : '';
    $token = $bearerToken ?: ($_POST['token'] ?? $_GET['token'] ?? '');

    $validToken = (string) config('services.cron.secret_token', '');
    if ($validToken === '' || $validToken === 'dunes_cron_2026') {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Cron secret token must be configured.']);
        exit(1);
    }

    if (! is_string($token) || $token === '' || ! hash_equals($validToken, $token)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized cron token.']);
        exit(1);
    }
}

// Execute the Laravel scheduler
$status = $kernel->call('schedule:run');
$output = trim($kernel->output());

$heartbeat = now()->toIso8601String();
if ($status === 0) {
    \Illuminate\Support\Facades\Cache::put('scheduler_last_heartbeat', $heartbeat, 86400);
}

if ($isCli) {
    echo ($status === 0 ? 'Scheduler executed successfully at ' : 'Scheduler returned an error at ') . $heartbeat . ".\n";
    if ($output !== '') {
        echo $output . "\n";
    }
    exit($status);
}

header('Content-Type: application/json');
if ($status !== 0) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Scheduler returned an error.']);
    exit($status);
}

echo json_encode([
    'status' => 'success',
    'cron_active' => true,
    'server_time' => $heartbeat,
    'heartbeat' => $heartbeat,
    'output' => $output ?: 'No scheduled tasks needed to run right now.',
    'message' => 'Scheduler executed successfully.',
]);
