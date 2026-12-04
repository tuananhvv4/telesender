<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\MessageTemplate;
use App\Models\SavedMessageSnapshot;
use App\Models\ScheduleJob;
use App\Models\TelegramAccount;
use App\Models\TelegramGroup;
use App\Services\AccountSafetyPolicyService;
use App\Services\TelegramSavedMessageService;
use App\Services\TelegramService;
use DateTimeImmutable;
use DateTimeZone;

class QuickSendController extends Controller
{
    private TelegramAccount $accounts;
    private TelegramGroup $groups;
    private MessageTemplate $templates;
    private ScheduleJob $schedules;

    public function __construct()
    {
        $this->accounts = new TelegramAccount();
        $this->groups = new TelegramGroup();
        $this->templates = new MessageTemplate();
        $this->schedules = new ScheduleJob();
    }

    public function bootstrap(Request $request): void
    {
        $userId = (int) auth()->id();
        $safety = new AccountSafetyPolicyService(app()->db());
        $userAccounts = $this->accounts->listForUser($userId);
        $safety->preloadUsage(array_column($userAccounts, 'id'));
        $accounts = array_values(array_map(static function (array $account) use ($safety): array {
            $status = $safety->statusForAccount($account);
            return [
                'id' => (int) $account['id'],
                'name' => (string) $account['name'],
                'session_status' => (string) $account['session_status'],
                'is_active' => (bool) $account['is_active'],
                'safety_mode' => (string) $status['mode'],
                'safety_mode_label' => (string) $status['mode_label'],
                'hourly_count' => (int) $status['hourly_count'],
                'hourly_limit' => $status['hourly_limit'],
                'daily_count' => (int) $status['daily_count'],
                'daily_limit' => $status['daily_limit'],
                'min_gap_minutes' => (int) $status['min_gap_minutes'],
                'cooldown_until' => $account['cooldown_until'],
                'circuit_breaker_active' => (bool) $status['circuit_breaker_active'],
                'circuit_breaker_until' => $status['circuit_breaker_until'],
            ];
        }, $userAccounts));

        $groups = array_values(array_map(static fn (array $group): array => [
            'id' => (int) $group['id'],
            'telegram_account_id' => (int) $group['telegram_account_id'],
            'title' => (string) $group['title'],
            'topic_title' => (string) ($group['topic_title'] ?? ''),
            'is_active' => (bool) $group['is_active'],
            'can_post' => (bool) ($group['can_post'] ?? true),
            'permission_status' => (string) ($group['permission_status'] ?? 'unknown'),
            'permission_reason' => (string) ($group['permission_reason'] ?? ''),
        ], $this->groups->listForUser($userId)));

        $templates = array_values(array_map(static fn (array $template): array => [
            'id' => (int) $template['id'],
            'name' => (string) $template['name'],
            'mode' => (string) ($template['mode'] ?? 'text'),
            'source_account_id' => $template['source_account_id'] !== null ? (int) $template['source_account_id'] : null,
            'preview' => mb_substr((string) (($template['mode'] ?? 'text') === 'forward' ? ($template['source_preview'] ?? '') : $template['body']), 0, 180),
            'is_active' => (bool) $template['is_active'],
        ], $this->templates->listForUser($userId)));

        $this->jsonSuccess('Dữ liệu Quick Send đã sẵn sàng.', [
            'accounts' => $accounts,
            'groups' => $groups,
            'templates' => $templates,
            'default_timezone' => (string) config('app.timezone', 'Asia/Ho_Chi_Minh'),
        ]);
    }

    public function store(Request $request): void
    {
        $user = auth()->user() ?? [];
        $userId = (int) auth()->id();
        $accountId = (int) $request->input('telegram_account_id');
        $account = $this->accounts->findForUser($accountId, $userId);
        if ($account === null || (int) ($account['is_deleted'] ?? 0) === 1 || !(bool) ($account['is_active'] ?? false) || (string) ($account['session_status'] ?? '') !== 'active') {
            $this->jsonError('Hãy chọn một Telegram account đang hoạt động.');
        }

        $groupIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) $request->input('telegram_group_ids', [])
        ))));
        $groupsById = [];
        foreach ($this->groups->listForUser($userId) as $group) {
            $groupsById[(int) $group['id']] = $group;
        }
        if ($groupIds === []) {
            $this->jsonError('Hãy chọn ít nhất một nhóm, kênh hoặc topic.');
        }
        foreach ($groupIds as $groupId) {
            $group = $groupsById[$groupId] ?? null;
            if ($group === null || (int) $group['telegram_account_id'] !== $accountId) {
                $this->jsonError('Tất cả đích gửi phải thuộc Telegram account đã chọn.');
            }
            if (!(bool) $group['is_active'] || !(bool) ($group['can_post'] ?? true)) {
                $this->jsonError('Đích "' . (string) $group['title'] . '" đang tắt hoặc chưa có quyền đăng.');
            }
        }

        $scheduleLimit = auth()->access()->scheduleLimit($user);
        if (auth()->access()->limitReached($scheduleLimit, $this->schedules->count('user_id = :user_id AND status <> :completed', ['user_id' => $userId, 'completed' => 'completed']))) {
            $this->jsonError('Bạn đã chạm giới hạn schedule của tài khoản.');
        }

        $contentMode = trim((string) $request->input('content_mode', 'text'));
        $timezone = trim((string) $request->input('timezone', (string) config('app.timezone', 'Asia/Ho_Chi_Minh')));
        try {
            $zone = new DateTimeZone($timezone);
            $timing = trim((string) $request->input('delivery_timing', 'now'));
            $runAt = $timing === 'scheduled'
                ? new DateTimeImmutable((string) $request->input('scheduled_at'), $zone)
                : new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $runAtUtc = $runAt->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable) {
            $this->jsonError('Thời gian gửi hoặc timezone không hợp lệ.');
        }
        if ($runAtUtc < new DateTimeImmutable('-1 minute', new DateTimeZone('UTC'))) {
            $this->jsonError('Thời gian gửi không thể nằm trong quá khứ.');
        }
        $templateId = $this->resolveTemplate($request, $user, $userId, $account, $contentMode);

        $now = gmdate('Y-m-d H:i:s');
        $scheduleId = app()->db()->transaction(function () use ($userId, $accountId, $groupIds, $templateId, $timezone, $runAtUtc, $now): int {
            $id = $this->schedules->create([
                'user_id' => $userId,
                'telegram_account_id' => $accountId,
                'telegram_group_id' => $groupIds[0],
                'message_template_id' => $templateId,
                'timezone' => $timezone,
                'cron_expression' => '0 0 1 1 *',
                'schedule_type' => 'one_time',
                'schedule_config_json' => json_encode(['run_at' => $runAtUtc->format(DATE_ATOM)], JSON_UNESCAPED_UNICODE),
                'delivery_mode' => 'once',
                'next_run_at' => $runAtUtc->format('Y-m-d H:i:s'),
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
            $this->schedules->syncGroups($id, $groupIds);
            return $id;
        });

        $this->jsonSuccess('Đã đưa Quick Send vào hàng đợi an toàn.', [
            'schedule_id' => $scheduleId,
            'run_at' => $runAtUtc->format('Y-m-d H:i:s'),
            'redirect' => url('/schedules'),
        ], 201);
    }

    private function resolveTemplate(Request $request, array $user, int $userId, array $account, string $contentMode): int
    {
        if ($contentMode === 'template') {
            $template = $this->templates->findForUser((int) $request->input('message_template_id'), $userId);
            if ($template === null || !(bool) $template['is_active']) {
                $this->jsonError('Mẫu tin nhắn không hợp lệ hoặc đang tắt.');
            }
            if (($template['mode'] ?? 'text') === 'forward' && (int) ($template['source_account_id'] ?? 0) !== (int) $account['id']) {
                $this->jsonError('Mẫu Saved Messages chỉ gửi được bằng đúng account nguồn.');
            }
            return (int) $template['id'];
        }

        $now = gmdate('Y-m-d H:i:s');
        $name = 'Quick Send ' . (new DateTimeImmutable(
            'now',
            new DateTimeZone((string) config('app.timezone', 'Asia/Ho_Chi_Minh'))
        ))->format('d/m/Y H:i');

        if ($contentMode === 'saved') {
            $message = (new TelegramSavedMessageService(new TelegramService()))->find($account, (int) $request->input('source_message_id'));
            if ($message === null) {
                $this->jsonError('Không còn tìm thấy tin nhắn đã chọn trong Saved Messages.');
            }
            $preview = trim((string) ($message['message_text'] ?? ''));
            if ($preview === '') {
                $preview = '[' . (string) ($message['media_type'] ?? 'media') . ']';
            }
            return app()->db()->transaction(function () use ($userId, $account, $name, $preview, $message, $now): int {
                $templateId = $this->templates->create([
                    'user_id' => $userId,
                    'label_id' => null,
                    'name' => $name,
                    'body' => $preview,
                    'parse_mode' => 'TEXT',
                    'mode' => 'forward',
                    'source_account_id' => (int) $account['id'],
                    'source_message_id' => (int) $message['telegram_message_id'],
                    'source_message_ids_json' => json_encode([(int) $message['telegram_message_id']]),
                    'source_preview' => mb_substr($preview, 0, 500),
                    'source_media_type' => $message['media_type'] ?? null,
                    'source_message_date' => $message['telegram_created_at'] ?? null,
                    'origin' => 'quick_send',
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                (new SavedMessageSnapshot())->createFromMessage($userId, (int) $account['id'], $templateId, $message);
                return $templateId;
            });
        }

        $body = trim((string) $request->input('body'));
        if ($body === '') {
            $this->jsonError('Nội dung Quick Send không được để trống.');
        }
        $parseMode = trim((string) $request->input('parse_mode', 'HTML'));
        try {
            (new \App\Services\CustomEmojiService())->ensureTemplateIsValid($body, $parseMode, $userId);
        } catch (\Throwable $exception) {
            $this->jsonError($exception->getMessage());
        }
        return $this->templates->create([
            'user_id' => $userId,
            'label_id' => null,
            'name' => $name,
            'body' => $body,
            'parse_mode' => $parseMode,
            'mode' => 'text',
            'origin' => 'quick_send',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
