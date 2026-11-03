<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '27';
    public string $name = 'add_saved_message_snapshots';

    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS saved_message_snapshots (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                telegram_account_id BIGINT UNSIGNED NULL,
                template_id BIGINT UNSIGNED NOT NULL,
                telegram_message_id BIGINT UNSIGNED NOT NULL,
                grouped_id VARCHAR(190) NULL,
                message_text MEDIUMTEXT NULL,
                entities_json LONGTEXT NULL,
                media_type VARCHAR(40) NULL,
                media_file_name VARCHAR(255) NULL,
                media_mime_type VARCHAR(120) NULL,
                media_size BIGINT NULL,
                media_source_json LONGTEXT NULL,
                telegram_created_at DATETIME NULL,
                raw_type VARCHAR(80) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                CONSTRAINT fk_saved_snapshot_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_saved_snapshot_account FOREIGN KEY (telegram_account_id) REFERENCES telegram_accounts(id) ON DELETE SET NULL,
                CONSTRAINT fk_saved_snapshot_template FOREIGN KEY (template_id) REFERENCES message_templates(id) ON DELETE CASCADE,
                KEY idx_saved_snapshot_user_template (user_id, template_id),
                KEY idx_saved_snapshot_source (telegram_account_id, telegram_message_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'INSERT INTO saved_message_snapshots (
                user_id, telegram_account_id, template_id, telegram_message_id,
                message_text, media_type, telegram_created_at, raw_type, created_at, updated_at
             )
             SELECT mt.user_id, mt.source_account_id, mt.id, mt.source_message_id,
                    COALESCE(NULLIF(mt.source_preview, \'\'), NULLIF(mt.body, \'\')),
                    mt.source_media_type, mt.source_message_date, \'legacy_snapshot\', UTC_TIMESTAMP(), UTC_TIMESTAMP()
             FROM message_templates mt
             LEFT JOIN saved_message_snapshots sms ON sms.template_id = mt.id
             WHERE mt.mode = \'forward\'
               AND mt.source_message_id IS NOT NULL
               AND sms.id IS NULL'
        );
    }
};
