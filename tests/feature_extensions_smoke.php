<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\CronExpression;
use App\Controllers\ScheduleController;
use App\Services\SchedulerService;
use App\Services\TelegramService;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$app = Application::boot(base_path());
$db = $app->db();
$suffix = bin2hex(random_bytes(5));
$userId = null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $now = gmdate('Y-m-d H:i:s');
    $userId = $db->insert('users', [
        'name' => 'Feature smoke test',
        'email' => 'feature-' . $suffix . '@example.test',
        'password_hash' => password_hash($suffix, PASSWORD_DEFAULT),
        'role' => 'admin',
        'status' => 'active',
        'subscription_expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
        'max_telegram_accounts' => null,
        'max_schedule_jobs' => null,
        'can_override_safety_limits' => 1,
        'internal_note' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $accountId = $db->insert('telegram_accounts', [
        'user_id' => $userId,
        'name' => 'Feature account',
        'phone_number' => '+8499' . random_int(1000000, 9999999),
        'session_name' => 'feature_' . $suffix,
        'session_status' => 'active',
        'is_active' => 1,
        'safety_mode' => 'risk_accepted',
        'meta_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $groupId = $db->insert('telegram_groups', [
        'user_id' => $userId,
        'telegram_account_id' => $accountId,
        'title' => 'Feature group',
        'peer_identifier' => '-100000000099',
        'topic_id' => null,
        'topic_title' => null,
        'telegram_type' => 'supergroup',
        'can_post' => 1,
        'permission_status' => 'unknown',
        'notes' => null,
        'is_active' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $templateId = $db->insert('message_templates', [
        'user_id' => $userId,
        'label_id' => null,
        'name' => 'Feature template',
        'body' => 'Feature test',
        'parse_mode' => 'HTML',
        'mode' => 'text',
        'origin' => 'quick_send',
        'is_active' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $scheduleId = $db->insert('schedule_jobs', [
        'user_id' => $userId,
        'telegram_account_id' => $accountId,
        'telegram_group_id' => $groupId,
        'message_template_id' => $templateId,
        'timezone' => 'Asia/Ho_Chi_Minh',
        'cron_expression' => '0 0 1 1 *',
        'schedule_type' => 'one_time',
        'schedule_config_json' => null,
        'delivery_mode' => 'once',
        'next_run_at' => $now,
        'occurrence_due_at' => null,
        'last_run_at' => null,
        'completed_at' => null,
        'last_error' => null,
        'queue_reason_code' => null,
        'status' => 'active',
        'dispatch_locked_until' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $db->insert('schedule_job_groups', [
        'schedule_job_id' => $scheduleId,
        'telegram_group_id' => $groupId,
        'sort_order' => 0,
        'created_at' => $now,
    ]);

    $telegram = new class extends TelegramService {
        public int $sendCount = 0;

        public function inspectPostingPermission(array $account, string $peer, ?int $topicId = null): array
        {
            return [
                'can_post' => true,
                'status' => 'allowed',
                'reason' => null,
                'restricted_until' => null,
                'telegram_type' => 'supergroup',
                'username' => null,
                'member_count' => 10,
            ];
        }

        public function sendMessage(array $account, string $peer, string $message, string $parseMode = 'HTML', ?int $topicId = null): array
        {
            $this->sendCount++;
            return ['id' => 123];
        }
    };
    $job = array_merge($db->fetch('SELECT * FROM schedule_jobs WHERE id = :id', ['id' => $scheduleId]) ?? [], [
        'account_name' => 'Feature account',
        'phone_number' => '+84990000000',
        'session_name' => 'feature_' . $suffix,
        'session_status' => 'active',
        'account_active' => 1,
        'safety_mode' => 'risk_accepted',
        'circuit_breaker_until' => null,
        'circuit_breaker_reason' => null,
        'owner_role' => 'admin',
        'owner_status' => 'active',
        'owner_subscription_expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
        'template_name' => 'Feature template',
        'template_mode' => 'text',
        'body' => 'Feature test',
        'parse_mode' => 'HTML',
        'label_id' => null,
        'target_groups' => [[
            'id' => $groupId,
            'title' => 'Feature group',
            'peer_identifier' => '-100000000099',
            'topic_id' => null,
            'topic_title' => '',
            'can_post' => 1,
        ]],
    ]);
    $scheduler = new SchedulerService($db, $telegram, new CronExpression());
    $lockAccount = new ReflectionMethod(SchedulerService::class, 'lockAccount');
    $lockJob = new ReflectionMethod(SchedulerService::class, 'lockJob');
    $assert($lockAccount->invoke($scheduler, $accountId), 'Feature smoke test must acquire account lock.');
    $assert($lockJob->invoke($scheduler, $scheduleId), 'Feature smoke test must acquire schedule lock.');
    $dispatch = new ReflectionMethod(SchedulerService::class, 'dispatchOne');
    $dispatchLocked = static function (SchedulerService $service, array $dispatchJob, DateTimeImmutable $dispatchAt) use ($assert, $lockAccount, $lockJob, $dispatch): array {
        $assert($lockAccount->invoke($service, (int) $dispatchJob['telegram_account_id']), 'Smoke dispatch must acquire the account lock.');
        $assert($lockJob->invoke($service, (int) $dispatchJob['id']), 'Smoke dispatch must acquire the schedule lock.');

        return $dispatch->invoke($service, $dispatchJob, $dispatchAt, false, false, null);
    };
    $result = $dispatch->invoke(
        $scheduler,
        $job,
        new DateTimeImmutable('now', new DateTimeZone('UTC')),
        false,
        false,
        null
    );

    $stored = $db->fetch('SELECT status, next_run_at, completed_at FROM schedule_jobs WHERE id = :id', ['id' => $scheduleId]);
    $permission = $db->fetch('SELECT can_post, permission_status, permission_checked_at FROM telegram_groups WHERE id = :id', ['id' => $groupId]);
    $assert($result['status'] === 'success', 'One-time dispatch must succeed through the existing scheduler.');
    $assert($telegram->sendCount === 1, 'One-time dispatch must send exactly once.');
    $assert(($stored['status'] ?? '') === 'completed' && $stored['next_run_at'] === null && !empty($stored['completed_at']), 'One-time schedule must become completed and clear next_run_at.');
    $assert((int) ($permission['can_post'] ?? 0) === 1 && ($permission['permission_status'] ?? '') === 'allowed' && !empty($permission['permission_checked_at']), 'Posting permission must be refreshed before sending.');

    $newSchedule = static function (array $overrides = []) use ($db, $userId, $accountId, $groupId, $templateId, $now): int {
        return $db->insert('schedule_jobs', array_merge([
            'user_id' => $userId,
            'telegram_account_id' => $accountId,
            'telegram_group_id' => $groupId,
            'message_template_id' => $templateId,
            'timezone' => 'Asia/Ho_Chi_Minh',
            'cron_expression' => '0 0 1 1 *',
            'schedule_type' => 'one_time',
            'schedule_config_json' => null,
            'delivery_mode' => 'once',
            'next_run_at' => $now,
            'occurrence_due_at' => null,
            'last_run_at' => null,
            'completed_at' => null,
            'last_error' => null,
            'queue_reason_code' => null,
            'status' => 'active',
            'dispatch_locked_until' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
    };
    $target = static fn (int $id, string $title, string $peer): array => [
        'id' => $id,
        'title' => $title,
        'peer_identifier' => $peer,
        'topic_id' => null,
        'topic_title' => '',
        'can_post' => 1,
    ];
    $jobFor = static function (int $id, array $targets) use ($db, $suffix): array {
        return array_merge($db->fetch('SELECT * FROM schedule_jobs WHERE id = :id', ['id' => $id]) ?? [], [
            'account_name' => 'Feature account',
            'phone_number' => '+84990000000',
            'session_name' => 'feature_' . $suffix,
            'session_status' => 'active',
            'account_active' => 1,
            'last_sent_at' => null,
            'cooldown_until' => null,
            'cooldown_reason' => null,
            'safety_mode' => 'risk_accepted',
            'circuit_breaker_until' => null,
            'circuit_breaker_reason' => null,
            'owner_role' => 'admin',
            'owner_status' => 'active',
            'owner_subscription_expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
            'template_name' => 'Feature template',
            'template_mode' => 'text',
            'body' => 'Feature test',
            'parse_mode' => 'HTML',
            'label_id' => null,
            'target_groups' => $targets,
        ]);
    };

    $staleAt = gmdate('Y-m-d H:i:s', time() - 7200);
    $staleScheduleId = $newSchedule(['next_run_at' => $staleAt, 'occurrence_due_at' => $staleAt]);
    $staleJob = $jobFor($staleScheduleId, [$target($groupId, 'Feature group', '-100000000099')]);
    $normalize = new ReflectionMethod(SchedulerService::class, 'normalizeAccountQueue');
    $normalized = $normalize->invoke(
        new SchedulerService($db, $telegram, new CronExpression()),
        [$staleJob],
        new DateTimeImmutable('now', new DateTimeZone('UTC'))
    );
    $staleStored = $db->fetch('SELECT status, queue_reason_code FROM schedule_jobs WHERE id = :id', ['id' => $staleScheduleId]);
    $assert(count($normalized) === 1, 'An overdue one-time job must remain in the account queue.');
    $assert(($staleStored['status'] ?? '') === 'active' && ($staleStored['queue_reason_code'] ?? '') !== 'stale_occurrence_skipped', 'An overdue one-time job must not use recurring stale-occurrence logic.');

    $retryScheduleId = $newSchedule();
    $retryTarget = $target($groupId, 'Feature group', '-100000000099');
    $db->insert('schedule_job_groups', [
        'schedule_job_id' => $retryScheduleId,
        'telegram_group_id' => $groupId,
        'sort_order' => 0,
        'created_at' => $now,
    ]);
    $retryTelegram = new class extends TelegramService {
        public int $sendCount = 0;

        public function inspectPostingPermission(array $account, string $peer, ?int $topicId = null): array
        {
            return ['can_post' => true, 'status' => 'allowed', 'reason' => null, 'restricted_until' => null, 'telegram_type' => 'supergroup', 'username' => null, 'member_count' => 10];
        }

        public function sendMessage(array $account, string $peer, string $message, string $parseMode = 'HTML', ?int $topicId = null): array
        {
            $this->sendCount++;
            if ($this->sendCount === 1) {
                throw new RuntimeException('FLOOD_WAIT_120');
            }
            return ['id' => 456];
        }
    };
    $retryScheduler = new SchedulerService($db, $retryTelegram, new CronExpression());
    $firstRetryResult = $dispatchLocked(
        $retryScheduler,
        $jobFor($retryScheduleId, [$retryTarget]),
        new DateTimeImmutable('now', new DateTimeZone('UTC'))
    );
    $retryStored = $db->fetch('SELECT * FROM schedule_jobs WHERE id = :id', ['id' => $retryScheduleId]) ?? [];
    $assert($firstRetryResult['status'] === 'error', 'The initial FLOOD_WAIT attempt must be recorded as an error.');
    $assert(($retryStored['status'] ?? '') === 'active' && !empty($retryStored['next_run_at']) && !empty($retryStored['occurrence_due_at']) && empty($retryStored['completed_at']), 'A retryable one-time failure must remain active and preserve its occurrence.');

    $retryNow = new DateTimeImmutable((string) $retryStored['next_run_at'], new DateTimeZone('UTC'));
    $db->update('telegram_accounts', [
        'cooldown_until' => null,
        'cooldown_reason' => null,
        'circuit_breaker_until' => null,
        'circuit_breaker_reason' => null,
    ], 'id = :id', ['id' => $accountId]);
    $secondRetryResult = $dispatchLocked(
        $retryScheduler,
        $jobFor($retryScheduleId, [$retryTarget]),
        $retryNow
    );
    $retryCompleted = $db->fetch('SELECT status, next_run_at, occurrence_due_at, completed_at FROM schedule_jobs WHERE id = :id', ['id' => $retryScheduleId]);
    $assert($secondRetryResult['status'] === 'success' && $retryTelegram->sendCount === 2, 'A failed retryable target must actually be retried once the guard expires.');
    $assert(($retryCompleted['status'] ?? '') === 'completed' && $retryCompleted['next_run_at'] === null && $retryCompleted['occurrence_due_at'] === null && !empty($retryCompleted['completed_at']), 'A successful retry must complete the one-time job.');

    $secondGroupId = $db->insert('telegram_groups', [
        'user_id' => $userId,
        'telegram_account_id' => $accountId,
        'title' => 'Feature group 2',
        'peer_identifier' => '-100000000100',
        'topic_id' => null,
        'topic_title' => null,
        'telegram_type' => 'supergroup',
        'can_post' => 1,
        'permission_status' => 'allowed',
        'notes' => null,
        'is_active' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $partialDueAt = gmdate('Y-m-d H:i:s', time() - 60);
    $partialScheduleId = $newSchedule([
        'next_run_at' => $now,
        'occurrence_due_at' => $partialDueAt,
        'queue_reason_code' => 'telegram_flood_wait',
    ]);
    $partialRunKey = 'schedule_' . $partialScheduleId . '_'
        . (new DateTimeImmutable($partialDueAt, new DateTimeZone('UTC')))->format('YmdHis');
    $insertLog = static function (int $targetId, string $status, string $requestId) use ($db, $userId, $partialScheduleId, $partialRunKey, $accountId, $templateId, $now): void {
        $db->insert('dispatch_logs', [
            'user_id' => $userId,
            'schedule_job_id' => $partialScheduleId,
            'schedule_run_key' => $partialRunKey,
            'telegram_account_id' => $accountId,
            'telegram_group_id' => $targetId,
            'message_template_id' => $templateId,
            'template_name_snapshot' => 'Feature template',
            'message_body_snapshot' => 'Feature test',
            'parse_mode_snapshot' => 'HTML',
            'label_id' => null,
            'request_id' => $requestId,
            'status' => $status,
            'safety_mode_snapshot' => 'risk_accepted',
            'safety_override_used' => 0,
            'safety_usage_snapshot_json' => '{}',
            'message_preview' => 'Feature test',
            'response_payload' => $status === 'success' ? '{"id":789}' : null,
            'error_message' => $status === 'error' ? 'FLOOD_WAIT_120' : null,
            'sent_at' => $now,
            'created_at' => $now,
        ]);
    };
    $insertLog($groupId, 'error', 'failed_before_retry');
    $insertLog($secondGroupId, 'success', 'successful_before_retry');
    $partialTelegram = new class extends TelegramService {
        public array $sentPeers = [];

        public function inspectPostingPermission(array $account, string $peer, ?int $topicId = null): array
        {
            return ['can_post' => true, 'status' => 'allowed', 'reason' => null, 'restricted_until' => null, 'telegram_type' => 'supergroup', 'username' => null, 'member_count' => 10];
        }

        public function sendMessage(array $account, string $peer, string $message, string $parseMode = 'HTML', ?int $topicId = null): array
        {
            $this->sentPeers[] = $peer;
            return ['id' => 790];
        }
    };
    $partialResult = $dispatchLocked(
        new SchedulerService($db, $partialTelegram, new CronExpression()),
        $jobFor($partialScheduleId, [
            $target($groupId, 'Feature group', '-100000000099'),
            $target($secondGroupId, 'Feature group 2', '-100000000100'),
        ]),
        new DateTimeImmutable('now', new DateTimeZone('UTC'))
    );
    $partialLogs = $db->fetchAll('SELECT telegram_group_id, status, request_id FROM dispatch_logs WHERE schedule_job_id = :id ORDER BY telegram_group_id', ['id' => $partialScheduleId]);
    $assert($partialResult['status'] === 'success' && $partialTelegram->sentPeers === ['-100000000099'], 'Retry must send only the previously failed target and skip a target that already succeeded.');
    $assert(count($partialLogs) === 2 && ($partialLogs[0]['status'] ?? '') === 'success' && ($partialLogs[1]['request_id'] ?? '') === 'successful_before_retry', 'Retry must reuse the failed log slot without duplicating or replacing the successful target log.');

    $recurringScheduleId = $newSchedule([
        'cron_expression' => '* * * * *',
        'schedule_type' => 'advanced',
        'delivery_mode' => 'recurring',
    ]);
    $recurringTelegram = new class extends TelegramService {
        public function sendMessage(array $account, string $peer, string $message, string $parseMode = 'HTML', ?int $topicId = null): array
        {
            return ['id' => 900];
        }
    };
    $recurringResult = $dispatchLocked(
        new SchedulerService($db, $recurringTelegram, new CronExpression()),
        $jobFor($recurringScheduleId, [$retryTarget]),
        new DateTimeImmutable('now', new DateTimeZone('UTC'))
    );
    $recurringStored = $db->fetch('SELECT status, next_run_at, completed_at FROM schedule_jobs WHERE id = :id', ['id' => $recurringScheduleId]);
    $assert($recurringResult['status'] === 'success' && ($recurringStored['status'] ?? '') === 'active' && !empty($recurringStored['next_run_at']) && empty($recurringStored['completed_at']), 'Recurring schedules must continue advancing normally.');

    $templateMatcher = new ReflectionMethod(ScheduleController::class, 'templateMatchesAccount');
    $controller = new ScheduleController();
    $assert($templateMatcher->invoke($controller, ['mode' => 'text'], $accountId), 'Text templates may be used with the selected account.');
    $assert($templateMatcher->invoke($controller, ['mode' => 'forward', 'source_account_id' => $accountId], $accountId), 'A forward template must allow its source account.');
    $assert(!$templateMatcher->invoke($controller, ['mode' => 'forward', 'source_account_id' => $accountId + 1], $accountId), 'A forward template must reject a different Telegram account before persistence.');

    echo "Feature extensions smoke test passed.\n";
} finally {
    if ($userId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $userId]);
    }
}
