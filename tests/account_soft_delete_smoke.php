<?php

declare(strict_types=1);

use App\Controllers\TelegramAccountController;
use App\Core\Application;
use App\Core\CronExpression;
use App\Models\ScheduleJob;
use App\Models\TelegramAccount;
use App\Models\TelegramGroup;
use App\Services\SchedulerService;
use App\Services\TelegramAccountLockService;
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
        'name' => 'Soft delete smoke test',
        'email' => 'soft-delete-' . $suffix . '@example.test',
        'password_hash' => password_hash($suffix, PASSWORD_DEFAULT),
        'role' => 'admin',
        'status' => 'active',
        'subscription_expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
        'max_telegram_accounts' => null,
        'max_schedule_jobs' => null,
        'can_override_safety_limits' => 0,
        'internal_note' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $accountId = $db->insert('telegram_accounts', [
        'user_id' => $userId,
        'name' => 'Soft delete account',
        'phone_number' => '+8498' . random_int(1000000, 9999999),
        'session_name' => 'soft_delete_' . $suffix,
        'session_status' => 'active',
        'is_active' => 1,
        'is_deleted' => 0,
        'meta_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $groupId = $db->insert('telegram_groups', [
        'user_id' => $userId,
        'telegram_account_id' => $accountId,
        'title' => 'Soft delete group',
        'peer_identifier' => '-100000000099',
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
    $templateId = $db->insert('message_templates', [
        'user_id' => $userId,
        'label_id' => null,
        'name' => 'Soft delete template',
        'body' => 'Soft delete test',
        'parse_mode' => 'HTML',
        'mode' => 'text',
        'origin' => 'manual',
        'is_active' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $newSchedule = static function (array $overrides = []) use ($db, $userId, $accountId, $groupId, $templateId, $now): int {
        $id = $db->insert('schedule_jobs', array_merge([
            'user_id' => $userId,
            'telegram_account_id' => $accountId,
            'telegram_group_id' => $groupId,
            'message_template_id' => $templateId,
            'timezone' => 'UTC',
            'cron_expression' => '* * * * *',
            'schedule_type' => 'advanced',
            'schedule_config_json' => null,
            'delivery_mode' => 'recurring',
            'next_run_at' => gmdate('Y-m-d H:i:s', time() - 120),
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
        $db->insert('schedule_job_groups', [
            'schedule_job_id' => $id,
            'telegram_group_id' => $groupId,
            'sort_order' => 0,
            'created_at' => $now,
        ]);
        return $id;
    };

    $recurringId = $newSchedule();
    $pastOneTimeId = $newSchedule([
        'schedule_type' => 'one_time',
        'delivery_mode' => 'once',
        'next_run_at' => gmdate('Y-m-d H:i:s', time() - 3600),
    ]);
    $futureOneTime = gmdate('Y-m-d H:i:s', time() + 3600);
    $futureOneTimeId = $newSchedule([
        'schedule_type' => 'one_time',
        'delivery_mode' => 'once',
        'next_run_at' => $futureOneTime,
    ]);

    $accounts = new TelegramAccount();
    $groups = new TelegramGroup();
    $schedules = new ScheduleJob();
    $assert($accounts->findForUser($accountId, $userId) !== null, 'Visible account must be available before soft delete.');
    $assert($groups->findForUser($groupId, $userId) !== null, 'Group must be available before soft delete.');
    $assert($schedules->findForUser($recurringId, $userId) !== null, 'Schedule must be available before soft delete.');

    $db->update('telegram_accounts', [
        'is_deleted' => 1,
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ], 'id = :id', ['id' => $accountId]);

    $assert($accounts->findForUser($accountId, $userId) === null, 'Soft-deleted account must not be returned to user operations.');
    $assert($accounts->visibleCountForUser($userId) === 0, 'Soft-deleted account must not consume account quota.');
    $assert($groups->findForUser($groupId, $userId) === null && $groups->listForUser($userId) === [], 'Groups of a soft-deleted account must be hidden.');
    $assert($schedules->findForUser($recurringId, $userId) === null && $schedules->listForUser($userId) === [], 'Schedules of a soft-deleted account must be hidden.');
    $assert((new TelegramAccountLockService($db))->acquireDispatch($accountId, 60) === null, 'A soft-deleted account must not acquire an operation lock.');

    $telegram = new class extends TelegramService {
        public function sendMessage(array $account, string $peer, string $message, string $parseMode = 'HTML', ?int $topicId = null): array
        {
            throw new RuntimeException('Scheduler attempted to send with a soft-deleted account.');
        }
    };
    $assert((new SchedulerService($db, $telegram, new CronExpression()))->dispatchDueJobs() === [], 'Scheduler must ignore jobs belonging to a soft-deleted account.');

    $db->update('telegram_accounts', [
        'is_deleted' => 0,
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ], 'id = :id', ['id' => $accountId]);
    $prepareRestore = new ReflectionMethod(TelegramAccountController::class, 'prepareSchedulesAfterRestore');
    $prepareRestore->invoke(new TelegramAccountController(), $accountId, gmdate('Y-m-d H:i:s'));

    $recurring = $db->fetch('SELECT status, next_run_at FROM schedule_jobs WHERE id = :id', ['id' => $recurringId]);
    $pastOneTime = $db->fetch('SELECT status, last_error FROM schedule_jobs WHERE id = :id', ['id' => $pastOneTimeId]);
    $future = $db->fetch('SELECT status, next_run_at FROM schedule_jobs WHERE id = :id', ['id' => $futureOneTimeId]);
    $assert($accounts->findForUser($accountId, $userId) !== null, 'Restored account must become visible again.');
    $assert(($recurring['status'] ?? '') === 'active' && (string) ($recurring['next_run_at'] ?? '') > gmdate('Y-m-d H:i:s'), 'Recurring schedule must resume from a future occurrence.');
    $assert(($pastOneTime['status'] ?? '') === 'paused' && str_contains((string) ($pastOneTime['last_error'] ?? ''), 'quá hạn'), 'Expired one-time schedule must be paused after restore.');
    $assert(($future['status'] ?? '') === 'active' && ($future['next_run_at'] ?? '') === $futureOneTime, 'Future one-time schedule must remain active and keep its delivery time.');

    echo "Account soft delete smoke test passed.\n";
} finally {
    if ($userId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $userId]);
    }
}
