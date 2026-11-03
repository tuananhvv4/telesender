<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '25';
    public string $name = 'add_telegram_account_soft_delete';

    public function up(PDO $pdo): void
    {
        if ($pdo->query("SHOW COLUMNS FROM telegram_accounts LIKE 'is_deleted'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE telegram_accounts
                 ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active'
            );
        }

        if ($pdo->query("SHOW INDEX FROM telegram_accounts WHERE Key_name = 'idx_telegram_accounts_user_deleted'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE telegram_accounts
                 ADD KEY idx_telegram_accounts_user_deleted (user_id, is_deleted)'
            );
        }

        $duplicate = $pdo->query(
            'SELECT 1
             FROM telegram_accounts
             GROUP BY user_id, phone_number
             HAVING COUNT(*) > 1
             LIMIT 1'
        )->fetch(PDO::FETCH_ASSOC);

        if (
            $duplicate === false
            && $pdo->query("SHOW INDEX FROM telegram_accounts WHERE Key_name = 'uq_telegram_accounts_user_phone'")->fetchAll() === []
        ) {
            $pdo->exec(
                'ALTER TABLE telegram_accounts
                 ADD UNIQUE KEY uq_telegram_accounts_user_phone (user_id, phone_number)'
            );
        }
    }
};
