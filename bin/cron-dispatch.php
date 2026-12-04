#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Core\Application;
use App\Services\CronRunnerService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap/autoload.php';

if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}

try {
    $app = Application::boot(dirname(__DIR__));
    $results = (new CronRunnerService($app->db()))->runDelivery(null);

    echo json_encode([
        'ok' => true,
        'executed_at' => gmdate(DATE_ATOM),
        'results' => $results,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, json_encode([
        'ok' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}
