<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\CronExpression;
use App\Core\Database;
use Throwable;

class CronRunnerService
{
    public function __construct(private readonly Database $db)
    {
    }

    public function runDelivery(?int $maxRuntimeSeconds = null): array
    {
        $monitor = new WorkerRunService($this->db);
        $run = $monitor->start(WorkerRunService::DELIVERY);

        try {
            $service = new SchedulerService($this->db, new TelegramService(), new CronExpression());
            $results = $service->dispatchDueJobs($maxRuntimeSeconds);
            $this->runPeriodicCleanup($monitor);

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
                'retry' => count(array_filter(
                    $results,
                    static fn (array $result): bool => !empty($result['next_run_at']) && (string) ($result['status'] ?? '') !== 'success'
                )),
            ], $results);

            return $results;
        } catch (Throwable $exception) {
            $monitor->finish($run, ['processed' => 0, 'success' => 0, 'failed' => 1, 'retry' => 0], [], $exception);
            throw $exception;
        }
    }

    public function runInbox(): array
    {
        $monitor = new WorkerRunService($this->db);
        $run = $monitor->start(WorkerRunService::INBOX);

        try {
            $service = new TelegramInboxSyncService(
                $this->db,
                new TelegramService(),
                new TelegramMessageNormalizer(),
                new TelegramAccountLockService($this->db)
            );
            $results = $service->run();
            $monitor->finish($run, [
                'processed' => (int) ($results['processed'] ?? 0),
                'success' => (int) ($results['completed'] ?? 0),
                'failed' => count((array) ($results['errors'] ?? [])),
                'retry' => (int) ($results['rescheduled'] ?? 0),
            ], $results);

            return $results;
        } catch (Throwable $exception) {
            $monitor->finish($run, ['processed' => 0, 'success' => 0, 'failed' => 1, 'retry' => 0], [], $exception);
            throw $exception;
        }
    }

    private function runPeriodicCleanup(WorkerRunService $monitor): void
    {
        $markerFile = storage_path('cache/cron-cleanup.ts');
        if (is_file($markerFile)) {
            $lastRun = (int) @file_get_contents($markerFile);
            if ($lastRun > 0 && (time() - $lastRun) < 3600) {
                return;
            }
        }

        $cacheDir = dirname($markerFile);
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        @file_put_contents($markerFile, (string) time(), LOCK_EX);

        $policy = new AccountSafetyPolicyService($this->db, new CronExpression());
        $policy->cleanupExpired();
        (new NotificationService($this->db))->cleanupExpired($policy->auditRetentionDays());
        $monitor->cleanupExpired();

        try {
            (new \App\Models\PaymentOrder())->expireOverduePending();
        } catch (Throwable) {
            // Ignore when migration 28 has not been applied yet.
        }
    }
}
