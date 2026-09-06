<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '21';
    public string $name = 'add_telegram_group_posting_permissions';

    public function up(PDO $pdo): void
    {
        $columns = [
            'telegram_type' => "VARCHAR(30) NULL AFTER topic_title",
            'username' => "VARCHAR(190) NULL AFTER telegram_type",
            'member_count' => "INT UNSIGNED NULL AFTER username",
            'can_post' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER member_count",
            'permission_status' => "VARCHAR(40) NOT NULL DEFAULT 'unknown' AFTER can_post",
            'permission_reason' => "VARCHAR(500) NULL AFTER permission_status",
            'permission_checked_at' => "DATETIME NULL AFTER permission_reason",
            'restricted_until' => "DATETIME NULL AFTER permission_checked_at",
            'last_synced_at' => "DATETIME NULL AFTER restricted_until",
            'last_seen_at' => "DATETIME NULL AFTER last_synced_at",
        ];

        foreach ($columns as $name => $definition) {
            if ($pdo->query("SHOW COLUMNS FROM telegram_groups LIKE " . $pdo->quote($name))->fetchAll() === []) {
                $pdo->exec("ALTER TABLE telegram_groups ADD COLUMN {$name} {$definition}");
            }
        }

        if ($pdo->query("SHOW INDEX FROM telegram_groups WHERE Key_name = 'idx_telegram_groups_posting' ")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE telegram_groups
                 ADD KEY idx_telegram_groups_posting (telegram_account_id, is_active, can_post, permission_status)'
            );
        }
    }
};
