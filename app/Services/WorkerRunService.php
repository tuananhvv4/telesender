<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

class WorkerRunService
{
    public const DELIVERY = 'telegram_delivery';
    public const INBOX = 'telegram_inbox';

    public function __construct(private readonly Database $db)
    {
    }

    public function start(string $workerType): ?array
    {
        try {
            $startedAt = gmdate('Y-m-d H:i:s');
            $id = $this->db->insert('worker_runs', [
                'worker_type' => $workerType,
                'status' => 'running',
                'processed_count' => 0,
                'success_count' => 0,
                'failed_count' => 0,
                'retry_count' => 0,
                'duration_ms' => null,
                'error_message' => null,
                'result_json' => null,
                'started_at' => $startedAt,
                'finished_at' => null,
                'created_at' => $startedAt,
            ]);

            return ['id' => $id, 'started_microtime' => microtime(true)];
        } catch (Throwable) {
            // Monitoring must never stop the delivery cron during a rolling deploy.
            return null;
        }
    }

    public function finish(?array $run, array $metrics, array $result = [], ?Throwable $exception = null): void
    {
        if ($run === null) {
            return;
        }

        try {
            $failed = max(0, (int) ($metrics['failed'] ?? 0));
            $retry = max(0, (int) ($metrics['retry'] ?? 0));
            $status = $exception !== null
                ? 'failed'
                : ($failed > 0 ? 'partial' : ((int) ($metrics['processed'] ?? 0) > 0 ? 'success' : 'idle'));

            $this->db->update('worker_runs', [
                'status' => $status,
                'processed_count' => max(0, (int) ($metrics['processed'] ?? 0)),
                'success_count' => max(0, (int) ($metrics['success'] ?? 0)),
                'failed_count' => $failed,
                'retry_count' => $retry,
                'duration_ms' => max(0, (int) round((microtime(true) - (float) $run['started_microtime']) * 1000)),
                'error_message' => $exception?->getMessage(),
                'result_json' => $result !== [] ? json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'finished_at' => gmdate('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => (int) $run['id']]);
        } catch (Throwable) {
            // Delivery result is more important than observability persistence.
        }
    }

    public function cleanupExpired(?int $retentionDays = null): void
    {
        $days = max(1, $retentionDays ?? (int) config('safety.worker_run_retention_days', 14));

        try {
            $this->db->query(
                'DELETE FROM worker_runs WHERE started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . $days . ' DAY)'
            );
        } catch (Throwable) {
            // Cleanup must never interrupt the delivery cron.
        }
    }

    public function dashboard(int $limit = 100): array
    {
        try {
            $summary = $this->db->fetch(
                "SELECT
                    SUM(status = 'running' AND started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) AS active_count,
                    COUNT(*) AS runs_24h,
                    COALESCE(SUM(success_count), 0) AS success_total,
                    COALESCE(SUM(failed_count), 0) AS failed_total,
                    MAX(started_at) AS last_started_at
                 FROM worker_runs
                 WHERE started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)"
            ) ?? [];
            $runs = $this->db->fetchAll(
                'SELECT * FROM worker_runs ORDER BY id DESC LIMIT ' . max(1, min(200, $limit))
            );

            foreach ($runs as &$run) {
                if ((string) ($run['status'] ?? '') === 'running'
                    && (string) ($run['started_at'] ?? '') < gmdate('Y-m-d H:i:s', time() - 600)) {
                    $run['status'] = 'stale';
                }
            }
            unset($run);

            return [
                'available' => true,
                'summary' => [
                    'active_count' => (int) ($summary['active_count'] ?? 0),
                    'runs_24h' => (int) ($summary['runs_24h'] ?? 0),
                    'success_total' => (int) ($summary['success_total'] ?? 0),
                    'failed_total' => (int) ($summary['failed_total'] ?? 0),
                    'last_started_at' => $summary['last_started_at'] ?? null,
                ],
                'runs' => $runs,
            ];
        } catch (Throwable) {
            return [
                'available' => false,
                'summary' => [],
                'runs' => [],
            ];
        }
    }
}
