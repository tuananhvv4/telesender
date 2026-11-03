<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\DispatchLog;
use App\Models\MessageLabel;
use App\Models\MessageTemplate;
use App\Models\ScheduleJob;
use App\Models\TelegramAccount;
use App\Services\MigrationService;

class DashboardController extends Controller
{
    public function index(Request $request): void
    {
        $userId = (int) auth()->id();
        $accounts = new TelegramAccount();
        $labels = new MessageLabel();
        $templates = new MessageTemplate();
        $schedules = new ScheduleJob();
        $logs = new DispatchLog();
        $isSuperAdmin = user_is_super_admin();

        $data = [
            'title' => 'Tổng quan',
            'isSuperAdmin' => $isSuperAdmin,
        ];

        if ($isSuperAdmin) {
            $data['stats'] = $this->superAdminStats();
            $data['systemTokens'] = [
                'cron' => (string) config('services.tokens.cron', ''),
                'migrate' => (string) config('services.tokens.migrate', ''),
            ];
            $data['systemEndpoints'] = [
                'cron' => url('/cron/run?token=' . rawurlencode((string) config('services.tokens.cron', ''))),
                'migrate_base' => url('/system/migrate?token=' . rawurlencode((string) config('services.tokens.migrate', '')) . '&version='),
            ];
            $data['migrationReport'] = (new MigrationService(app()->db()->pdo()))->report();
            $data['recentLogs'] = $logs->recentForUser($userId, 6);
            $this->render('dashboard/index', $data);
            return;
        }

        $visibleResources = app()->db()->fetch(
            'SELECT
                (SELECT COUNT(*) FROM telegram_groups tg INNER JOIN telegram_accounts ta ON ta.id = tg.telegram_account_id WHERE tg.user_id = :groups_user_id AND ta.is_deleted = 0) AS groups_count,
                (SELECT COUNT(*) FROM schedule_jobs sj INNER JOIN telegram_accounts ta ON ta.id = sj.telegram_account_id WHERE sj.user_id = :schedules_user_id AND ta.is_deleted = 0) AS schedules_count',
            ['groups_user_id' => $userId, 'schedules_user_id' => $userId]
        ) ?? [];

        $this->render('dashboard/index', array_merge($data, [
            'stats' => [
                'accounts' => $accounts->count('user_id = :user_id AND is_deleted = 0', ['user_id' => $userId]),
                'groups' => (int) ($visibleResources['groups_count'] ?? 0),
                'labels' => $labels->count('user_id = :user_id', ['user_id' => $userId]),
                'templates' => $templates->count('user_id = :user_id', ['user_id' => $userId]),
                'schedules' => (int) ($visibleResources['schedules_count'] ?? 0),
            ],
            'recentLogs' => $logs->recentForUser($userId, 8),
            'nextSchedules' => array_values(array_filter(
                $schedules->listForUser($userId),
                static fn (array $schedule): bool => (string) ($schedule['status'] ?? '') === 'active'
                    && !empty($schedule['next_run_at'])
            )),
        ]));
    }

    private function superAdminStats(): array
    {
        $row = app()->db()->fetch(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE role = 'admin') AS admins_total,
                (SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND (subscription_expires_at IS NULL OR subscription_expires_at >= UTC_TIMESTAMP())) AS admins_active,
                (SELECT COUNT(*) FROM users WHERE role = 'admin' AND subscription_expires_at IS NOT NULL AND subscription_expires_at < UTC_TIMESTAMP()) AS admins_expired,
                (SELECT COUNT(*) FROM users WHERE role = 'admin' AND status <> 'active') AS admins_inactive,
                (SELECT COUNT(*) FROM telegram_accounts ta INNER JOIN users u ON u.id = ta.user_id WHERE u.role = 'admin' AND ta.is_deleted = 0) AS accounts,
                (SELECT COUNT(*) FROM telegram_groups tg INNER JOIN telegram_accounts ta ON ta.id = tg.telegram_account_id INNER JOIN users u ON u.id = tg.user_id WHERE u.role = 'admin' AND ta.is_deleted = 0) AS groups,
                (SELECT COUNT(*) FROM message_templates mt INNER JOIN users u ON u.id = mt.user_id WHERE u.role = 'admin') AS templates,
                (SELECT COUNT(*) FROM schedule_jobs sj INNER JOIN telegram_accounts ta ON ta.id = sj.telegram_account_id INNER JOIN users u ON u.id = sj.user_id WHERE u.role = 'admin' AND ta.is_deleted = 0) AS schedules
             LIMIT 1"
        ) ?? [];

        return [
            'admins_total' => (int) ($row['admins_total'] ?? 0),
            'admins_active' => (int) ($row['admins_active'] ?? 0),
            'admins_expired' => (int) ($row['admins_expired'] ?? 0),
            'admins_inactive' => (int) ($row['admins_inactive'] ?? 0),
            'accounts' => (int) ($row['accounts'] ?? 0),
            'groups' => (int) ($row['groups'] ?? 0),
            'templates' => (int) ($row['templates'] ?? 0),
            'schedules' => (int) ($row['schedules'] ?? 0),
        ];
    }
}
