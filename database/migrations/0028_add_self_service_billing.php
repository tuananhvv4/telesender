<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration
{
    public string $version = '28';
    public string $name = 'add_self_service_billing';

    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS subscription_plans (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(60) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description TEXT NULL,
                price_vnd BIGINT UNSIGNED NOT NULL,
                duration_days INT UNSIGNED NOT NULL,
                max_telegram_accounts INT NULL,
                max_schedule_jobs INT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_subscription_plans_code (code),
                KEY idx_subscription_plans_active_sort (is_active, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $currentPlanColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'current_plan_id'")->fetchAll();
        if ($currentPlanColumn === []) {
            $pdo->exec(
                'ALTER TABLE users
                 ADD COLUMN current_plan_id BIGINT UNSIGNED NULL AFTER max_schedule_jobs'
            );
        }

        $userPlanFk = $pdo->query(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'users'
               AND CONSTRAINT_NAME = 'fk_users_current_plan'"
        )->fetchAll();
        if ($userPlanFk === []) {
            $pdo->exec(
                'ALTER TABLE users
                 ADD CONSTRAINT fk_users_current_plan
                 FOREIGN KEY (current_plan_id) REFERENCES subscription_plans(id) ON DELETE SET NULL'
            );
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS payment_orders (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_code VARCHAR(40) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                plan_id BIGINT UNSIGNED NULL,
                plan_name_snapshot VARCHAR(120) NOT NULL,
                amount_vnd BIGINT UNSIGNED NOT NULL,
                duration_days INT UNSIGNED NOT NULL,
                max_telegram_accounts INT NULL,
                max_schedule_jobs INT NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'pending\',
                paid_amount_vnd BIGINT UNSIGNED NULL,
                paid_at DATETIME NULL,
                expires_at DATETIME NOT NULL,
                sepay_transaction_id BIGINT UNSIGNED NULL,
                proration_summary TEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_payment_orders_code (order_code),
                KEY idx_payment_orders_user_status (user_id, status, id),
                KEY idx_payment_orders_status_expires (status, expires_at),
                CONSTRAINT fk_payment_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_payment_orders_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS sepay_transactions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                sepay_id VARCHAR(80) NOT NULL,
                gateway VARCHAR(80) NULL,
                account_number VARCHAR(60) NULL,
                transfer_type VARCHAR(20) NOT NULL,
                transfer_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
                content TEXT NULL,
                extracted_code VARCHAR(60) NULL,
                reference_code VARCHAR(120) NULL,
                transaction_date VARCHAR(40) NULL,
                payment_order_id BIGINT UNSIGNED NULL,
                process_status VARCHAR(30) NOT NULL,
                process_note TEXT NULL,
                raw_payload_json LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_sepay_transactions_sepay_id (sepay_id),
                KEY idx_sepay_transactions_status (process_status, id),
                KEY idx_sepay_transactions_order (payment_order_id),
                CONSTRAINT fk_sepay_transactions_order FOREIGN KEY (payment_order_id) REFERENCES payment_orders(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $actorColumn = $pdo->query("SHOW COLUMNS FROM user_subscription_adjustments LIKE 'actor_user_id'")->fetch();
        if (is_array($actorColumn) && strtoupper((string) ($actorColumn['Null'] ?? 'NO')) !== 'YES') {
            $actorFk = $pdo->query(
                "SELECT CONSTRAINT_NAME
                 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'user_subscription_adjustments'
                   AND CONSTRAINT_NAME = 'fk_subscription_adjustments_actor'"
            )->fetchAll();
            if ($actorFk !== []) {
                $pdo->exec('ALTER TABLE user_subscription_adjustments DROP FOREIGN KEY fk_subscription_adjustments_actor');
            }

            $pdo->exec('ALTER TABLE user_subscription_adjustments MODIFY COLUMN actor_user_id BIGINT UNSIGNED NULL');
            $pdo->exec(
                'ALTER TABLE user_subscription_adjustments
                 ADD CONSTRAINT fk_subscription_adjustments_actor
                 FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL'
            );
        }

        $sourceColumn = $pdo->query("SHOW COLUMNS FROM user_subscription_adjustments LIKE 'source'")->fetchAll();
        if ($sourceColumn === []) {
            $pdo->exec(
                "ALTER TABLE user_subscription_adjustments
                 ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT 'manual' AFTER note"
            );
        }

        $paymentOrderColumn = $pdo->query("SHOW COLUMNS FROM user_subscription_adjustments LIKE 'payment_order_id'")->fetchAll();
        if ($paymentOrderColumn === []) {
            $pdo->exec(
                'ALTER TABLE user_subscription_adjustments
                 ADD COLUMN payment_order_id BIGINT UNSIGNED NULL AFTER source'
            );
        }

        $paymentOrderFk = $pdo->query(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'user_subscription_adjustments'
               AND CONSTRAINT_NAME = 'fk_subscription_adjustments_payment_order'"
        )->fetchAll();
        if ($paymentOrderFk === []) {
            $pdo->exec(
                'ALTER TABLE user_subscription_adjustments
                 ADD CONSTRAINT fk_subscription_adjustments_payment_order
                 FOREIGN KEY (payment_order_id) REFERENCES payment_orders(id) ON DELETE SET NULL'
            );
        }

        $defaults = [
            'billing_enabled' => '0',
            'sepay_bank_code' => '',
            'sepay_account_number' => '',
            'sepay_account_name' => '',
            'sepay_order_prefix' => 'TS',
            'billing_order_ttl_minutes' => '30',
        ];

        $insert = $pdo->prepare(
            'INSERT INTO system_settings (key_name, value_text, created_at, updated_at)
             VALUES (:key_name, :value_text, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );

        foreach ($defaults as $key => $value) {
            $exists = $pdo->prepare('SELECT id FROM system_settings WHERE key_name = :key LIMIT 1');
            $exists->execute(['key' => $key]);

            if ($exists->fetch() !== false) {
                continue;
            }

            $insert->execute([
                'key_name' => $key,
                'value_text' => $value,
            ]);
        }
    }
};
