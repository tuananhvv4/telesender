<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\CronExpression;
use App\Core\Request;
use App\Core\Response;
use App\Services\MigrationService;
use App\Services\SchedulerService;
use App\Services\TelegramService;
use App\Services\AccountSafetyPolicyService;
use App\Services\NotificationService;
use App\Services\TelegramAccountLockService;
use App\Services\TelegramInboxSyncService;
use App\Services\TelegramMessageNormalizer;
use App\Services\WorkerRunService;
use Throwable;

class SystemController extends Controller
{
    public function cron(Request $request): void
    {
        $this->guardToken((string) $request->query('token'), (string) config('services.tokens.cron'));

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $monitor = new WorkerRunService(app()->db());
        $run = $monitor->start(WorkerRunService::DELIVERY);

        try {
            $service = new SchedulerService(app()->db(), new TelegramService(), new CronExpression());
            $results = $service->dispatchDueJobs();
            $policy = new AccountSafetyPolicyService(app()->db(), new CronExpression());
            $policy->cleanupExpired();
            (new NotificationService(app()->db()))->cleanupExpired($policy->auditRetentionDays());
            $successCount = array_sum(array_map(
                static fn (array $result): int => (int) ($result['success_count'] ?? 0),
                $results
            ));
            $targetCount = array_sum(array_map(
                static fn (array $result): int => (int) ($result['target_count'] ?? 0),
                $results
            ));
            $monitor->finish($run, [
                'processed' => $targetCount,
                'success' => $successCount,
                'failed' => max(0, $targetCount - $successCount),
                'retry' => count(array_filter($results, static fn (array $result): bool => !empty($result['next_run_at']) && (string) ($result['status'] ?? '') !== 'success')),
            ], $results);

            Response::json([
                'ok' => true,
                'executed_at' => gmdate(DATE_ATOM),
                'results' => $results,
            ]);
        } catch (Throwable $exception) {
            $monitor->finish($run, ['processed' => 0, 'success' => 0, 'failed' => 1, 'retry' => 0], [], $exception);
            throw $exception;
        }
    }

    public function migrate(Request $request): void
    {
        $this->guardToken((string) $request->query('token'), (string) config('services.tokens.migrate'));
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
        $this->guardToken((string) $request->query('token'), (string) config('services.tokens.cron'));

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $monitor = new WorkerRunService(app()->db());
        $run = $monitor->start(WorkerRunService::INBOX);

        try {
            $service = new TelegramInboxSyncService(
                app()->db(),
                new TelegramService(),
                new TelegramMessageNormalizer(),
                new TelegramAccountLockService(app()->db())
            );
            $results = $service->run();
            $monitor->finish($run, [
                'processed' => (int) ($results['processed'] ?? 0),
                'success' => (int) ($results['completed'] ?? 0),
                'failed' => count((array) ($results['errors'] ?? [])),
                'retry' => (int) ($results['rescheduled'] ?? 0),
            ], $results);

            Response::json([
                'ok' => true,
                'executed_at' => gmdate(DATE_ATOM),
                'results' => $results,
            ]);
        } catch (Throwable $exception) {
            $monitor->finish($run, ['processed' => 0, 'success' => 0, 'failed' => 1, 'retry' => 0], [], $exception);
            throw $exception;
        }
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

    private function guardToken(string $provided, string $expected): void
    {
        if ($expected === '' || !hash_equals($expected, $provided)) {
            Response::json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }
    }
}
