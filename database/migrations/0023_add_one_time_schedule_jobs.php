<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '23';
    public string $name = 'add_one_time_schedule_jobs';

    public function up(PDO $pdo): void
    {
        if ($pdo->query("SHOW COLUMNS FROM schedule_jobs LIKE 'delivery_mode'")->fetchAll() === []) {
            $pdo->exec(
                "ALTER TABLE schedule_jobs
                 ADD COLUMN delivery_mode VARCHAR(20) NOT NULL DEFAULT 'recurring' AFTER schedule_config_json"
            );
        }

        if ($pdo->query("SHOW COLUMNS FROM schedule_jobs LIKE 'completed_at'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE schedule_jobs
                 ADD COLUMN completed_at DATETIME NULL AFTER last_run_at'
            );
        }

        if ($pdo->query("SHOW INDEX FROM schedule_jobs WHERE Key_name = 'idx_schedule_jobs_delivery_mode'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE schedule_jobs
                 ADD KEY idx_schedule_jobs_delivery_mode (delivery_mode, status, next_run_at)'
            );
        }
    }
};
