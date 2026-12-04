<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\CronRunnerService;
use App\Services\MigrationService;

class SystemController extends Controller
{
    public function cron(Request $request): void
    {
        $this->guardToken($this->extractToken($request), (string) config('services.tokens.cron'));

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $maxRuntime = max(10, (int) config('safety.http_cron_runtime_seconds', 45));
        $results = (new CronRunnerService(app()->db()))->runDelivery($maxRuntime);

        Response::json([
            'ok' => true,
            'executed_at' => gmdate(DATE_ATOM),
            'results' => $results,
        ]);
    }

    public function migrate(Request $request): void
    {
        $this->guardToken($this->extractToken($request), (string) config('services.tokens.migrate'));
        $version = $request->query('version');

        $service = new MigrationService(app()->db()->pdo());
        Response::json([
            'ok' => true,
            'executed_at' => gmdate(DATE_ATOM),
            'migration' => $service->migrate($version ? (string) $version : null),
        ]);
    }

    public function inboxCron(Request $request): void
    {
        $this->guardToken($this->extractToken($request), (string) config('services.tokens.cron'));

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $results = (new CronRunnerService(app()->db()))->runInbox();

        Response::json([
            'ok' => true,
            'executed_at' => gmdate(DATE_ATOM),
            'results' => $results,
        ]);
    }

    public function health(Request $request): void
    {
        Response::json([
            'ok' => true,
            'app' => config('app.name'),
            'time' => gmdate(DATE_ATOM),
        ]);
    }

    public function assetVersion(Request $request): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        Response::json([
            'ok' => true,
            'version' => app_asset_version(),
        ]);
    }

    private function extractToken(Request $request): string
    {
        $authorization = trim((string) $request->header('Authorization', ''));
        if (stripos($authorization, 'Bearer ') === 0) {
            return trim(substr($authorization, 7));
        }

        foreach (['X-System-Token', 'X-Cron-Token'] as $headerName) {
            $headerToken = trim((string) $request->header($headerName, ''));
            if ($headerToken !== '') {
                return $headerToken;
            }
        }

        return (string) $request->query('token', '');
    }

    private function guardToken(string $provided, string $expected): void
    {
        if ($expected === '' || !hash_equals($expected, $provided)) {
            Response::json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }
    }
}
