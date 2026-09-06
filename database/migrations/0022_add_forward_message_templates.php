<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '22';
    public string $name = 'add_forward_message_templates';

    public function up(PDO $pdo): void
    {
        $columns = [
            'mode' => "VARCHAR(20) NOT NULL DEFAULT 'text' AFTER parse_mode",
            'source_account_id' => "BIGINT UNSIGNED NULL AFTER mode",
            'source_message_id' => "BIGINT UNSIGNED NULL AFTER source_account_id",
            'source_message_ids_json' => "LONGTEXT NULL AFTER source_message_id",
            'source_preview' => "TEXT NULL AFTER source_message_ids_json",
            'source_media_type' => "VARCHAR(40) NULL AFTER source_preview",
            'source_message_date' => "DATETIME NULL AFTER source_media_type",
            'origin' => "VARCHAR(30) NOT NULL DEFAULT 'manual' AFTER source_message_date",
        ];

        foreach ($columns as $name => $definition) {
            if ($pdo->query("SHOW COLUMNS FROM message_templates LIKE " . $pdo->quote($name))->fetchAll() === []) {
                $pdo->exec("ALTER TABLE message_templates ADD COLUMN {$name} {$definition}");
            }
        }

        if ($pdo->query("SHOW INDEX FROM message_templates WHERE Key_name = 'idx_message_templates_source_account'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE message_templates
                 ADD KEY idx_message_templates_source_account (source_account_id),
                 ADD CONSTRAINT fk_message_templates_source_account
                    FOREIGN KEY (source_account_id) REFERENCES telegram_accounts(id) ON DELETE SET NULL'
            );
        }
    }
};
