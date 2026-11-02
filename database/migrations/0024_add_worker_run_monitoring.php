<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '24';
    public string $name = 'add_worker_run_monitoring';

    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS worker_runs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                worker_type VARCHAR(40) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT \'running\',
                processed_count INT UNSIGNED NOT NULL DEFAULT 0,
                success_count INT UNSIGNED NOT NULL DEFAULT 0,
                failed_count INT UNSIGNED NOT NULL DEFAULT 0,
                retry_count INT UNSIGNED NOT NULL DEFAULT 0,
                duration_ms INT UNSIGNED NULL,
                error_message TEXT NULL,
                result_json LONGTEXT NULL,
                started_at DATETIME NOT NULL,
                finished_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                KEY idx_worker_runs_type_started (worker_type, started_at),
                KEY idx_worker_runs_status_started (status, started_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
};
