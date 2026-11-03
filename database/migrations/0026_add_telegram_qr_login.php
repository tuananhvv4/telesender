<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '26';
    public string $name = 'add_telegram_qr_login_fields';

    public function up(PDO $pdo): void
    {
        $phone = $pdo->query("SHOW COLUMNS FROM telegram_accounts LIKE 'phone_number'")->fetch(PDO::FETCH_ASSOC);
        if ($phone !== false && strtoupper((string) ($phone['Null'] ?? '')) !== 'YES') {
            $pdo->exec("ALTER TABLE telegram_accounts MODIFY phone_number VARCHAR(40) NULL");
        }

        if ($pdo->query("SHOW COLUMNS FROM telegram_accounts LIKE 'login_method'")->fetchAll() === []) {
            $pdo->exec(
                "ALTER TABLE telegram_accounts
                 ADD COLUMN login_method VARCHAR(20) NOT NULL DEFAULT 'otp' AFTER phone_number"
            );
        }

        if ($pdo->query("SHOW COLUMNS FROM telegram_accounts LIKE 'qr_expires_at'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE telegram_accounts
                 ADD COLUMN qr_expires_at DATETIME NULL AFTER login_method'
            );
        }

        if ($pdo->query("SHOW INDEX FROM telegram_accounts WHERE Key_name = 'idx_telegram_accounts_user_tg'")->fetchAll() === []) {
            $pdo->exec(
                'ALTER TABLE telegram_accounts
                 ADD KEY idx_telegram_accounts_user_tg (user_id, tg_user_id, is_deleted)'
            );
        }
    }
};
