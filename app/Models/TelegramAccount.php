<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class TelegramAccount extends Model
{
    protected string $table = 'telegram_accounts';
    protected array $fillable = [
        'user_id',
        'name',
        'phone_number',
        'login_method',
        'qr_expires_at',
        'session_name',
        'session_status',
        'is_active',
        'is_deleted',
        'tg_user_id',
        'tg_username',
        'last_connected_at',
        'last_sent_at',
        'cooldown_until',
        'cooldown_reason',
        'dispatch_locked_until',
        'operation_lock_type',
        'operation_lock_token',
        'safety_mode',
        'safety_mode_changed_at',
        'safety_mode_changed_by',
        'risk_acknowledged_at',
        'risk_acknowledged_by',
        'circuit_breaker_until',
        'circuit_breaker_reason',
        'meta_json',
        'created_at',
        'updated_at',
    ];

    public function find(int $id): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM telegram_accounts WHERE id = :id AND is_deleted = 0 LIMIT 1',
            ['id' => $id]
        );
    }

    public function findForUser(int $id, int $userId): ?array
    {
        return $this->db()->fetch(
            'SELECT *
             FROM telegram_accounts
             WHERE id = :id AND user_id = :user_id AND is_deleted = 0
             LIMIT 1',
            ['id' => $id, 'user_id' => $userId]
        );
    }

    public function findByPhoneForUserIncludingDeleted(int $userId, string $phoneNumber, bool $forUpdate = false): ?array
    {
        return $this->db()->fetch(
            'SELECT *
             FROM telegram_accounts
             WHERE user_id = :user_id AND phone_number = :phone_number
             ORDER BY is_deleted ASC, id DESC
             LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['user_id' => $userId, 'phone_number' => $phoneNumber]
        );
    }

    public function findByTelegramUserIdForUser(int $userId, int|string $telegramUserId, bool $forUpdate = false): ?array
    {
        return $this->db()->fetch(
            'SELECT *
             FROM telegram_accounts
             WHERE user_id = :user_id AND tg_user_id = :tg_user_id
             ORDER BY is_deleted ASC, id DESC
             LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['user_id' => $userId, 'tg_user_id' => (string) $telegramUserId]
        );
    }

    public function visibleCountForUser(int $userId): int
    {
        return $this->count(
            'user_id = :user_id AND is_deleted = 0',
            ['user_id' => $userId]
        );
    }

    public function cleanupAbandonedQrLogins(int $userId): void
    {
        $this->db()->update('telegram_accounts', [
            'is_deleted' => 1,
            'session_status' => 'expired',
            'qr_expires_at' => null,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], 'user_id = :user_id AND login_method = :login_method AND session_status IN (\'qr_pending\', \'password_required\') AND is_deleted = 0', [
            'user_id' => $userId,
            'login_method' => 'qr',
        ]);

        $this->db()->update('telegram_accounts', [
            'session_status' => 'expired',
            'qr_expires_at' => null,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], 'user_id = :user_id AND login_method = :login_method AND session_status IN (\'qr_pending\', \'password_required\') AND is_deleted = 1 AND updated_at < :expired_before', [
            'user_id' => $userId,
            'login_method' => 'qr',
            'expired_before' => gmdate('Y-m-d H:i:s', time() - 1800),
        ]);
    }

    public function listForUser(int $userId): array
    {
        return $this->db()->fetchAll(
            'SELECT *,
                (SELECT COUNT(*) FROM telegram_groups WHERE telegram_account_id = telegram_accounts.id) AS groups_count,
                (SELECT COUNT(*) FROM schedule_jobs WHERE telegram_account_id = telegram_accounts.id) AS schedules_count
             FROM telegram_accounts
             WHERE user_id = :user_id
               AND is_deleted = 0
             ORDER BY id DESC',
            ['user_id' => $userId]
        );
    }

    public function paginateForUser(int $userId, int $page = 1, int $perPage = 20): array
    {
        return $this->paginateQuery(
            'SELECT COUNT(*) AS aggregate
             FROM telegram_accounts
             WHERE user_id = :user_id
               AND is_deleted = 0',
            'SELECT *,
                (SELECT COUNT(*) FROM telegram_groups WHERE telegram_account_id = telegram_accounts.id) AS groups_count,
                (SELECT COUNT(*) FROM schedule_jobs WHERE telegram_account_id = telegram_accounts.id) AS schedules_count
             FROM telegram_accounts
             WHERE user_id = :user_id
               AND is_deleted = 0
             ORDER BY id DESC',
            ['user_id' => $userId],
            $page,
            $perPage
        );
    }

    public function firstConnectedForUser(int $userId): ?array
    {
        return $this->db()->fetch(
            'SELECT *
             FROM telegram_accounts
             WHERE user_id = :user_id
               AND session_status = :session_status
               AND is_deleted = 0
             ORDER BY is_active DESC, last_connected_at DESC, id DESC
             LIMIT 1',
            [
                'user_id' => $userId,
                'session_status' => 'active',
            ]
        );
    }

    public function paginateForSafetyAdmin(int $page = 1, int $perPage = 20, string $query = ''): array
    {
        $bindings = [];
        $searchSql = ' WHERE ta.is_deleted = 0';
        $query = trim($query);
        if ($query !== '') {
            $searchValue = '%' . $query . '%';
            $bindings['search_1'] = $searchValue;
            $bindings['search_2'] = $searchValue;
            $bindings['search_3'] = $searchValue;
            $searchSql .= ' AND (ta.name LIKE :search_1 OR u.name LIKE :search_2 OR u.email LIKE :search_3)';
        }

        return $this->paginateQuery(
            'SELECT COUNT(*) AS aggregate FROM telegram_accounts ta INNER JOIN users u ON u.id = ta.user_id' . $searchSql,
            'SELECT ta.*, u.name AS owner_name, u.email AS owner_email, u.can_override_safety_limits,
                    (SELECT COUNT(*) FROM schedule_jobs sj WHERE sj.telegram_account_id = ta.id AND sj.status = \'active\') AS schedules_count
             FROM telegram_accounts ta
             INNER JOIN users u ON u.id = ta.user_id' . $searchSql . '
             ORDER BY ta.safety_mode = \'risk_accepted\' DESC, ta.safety_mode = \'elevated\' DESC, ta.id DESC',
            $bindings,
            $page,
            $perPage
        );
    }
}
