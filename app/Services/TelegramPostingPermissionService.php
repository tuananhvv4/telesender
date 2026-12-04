<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class TelegramPostingPermissionService
{
    public function __construct(
        private readonly Database $db,
        private readonly TelegramService $telegram
    ) {
    }

    public function refresh(array $account, array $group): array
    {
        $permission = $this->telegram->inspectPostingPermission(
            $account,
            (string) $group['peer_identifier'],
            $group['topic_id'] !== null ? (int) $group['topic_id'] : null
        );
        $now = gmdate('Y-m-d H:i:s');
        $isUnknown = (string) ($permission['status'] ?? 'unknown') === 'unknown';
        $updates = [
            'can_post' => $isUnknown
                ? ((bool) ($group['can_post'] ?? true) ? 1 : 0)
                : ((bool) ($permission['can_post'] ?? false) ? 1 : 0),
            'permission_status' => (string) ($permission['status'] ?? 'unknown'),
            'permission_reason' => $permission['reason'] ?? null,
            'permission_checked_at' => $now,
            'restricted_until' => $permission['restricted_until'] ?? null,
            'last_seen_at' => !in_array((string) ($permission['status'] ?? ''), ['unavailable', 'unknown'], true)
                ? $now
                : ($group['last_seen_at'] ?? null),
            'updated_at' => $now,
        ];

        foreach (['telegram_type', 'username', 'member_count'] as $field) {
            if (($permission[$field] ?? null) !== null) {
                $updates[$field] = $permission[$field];
            }
        }

        $this->db->update('telegram_groups', $updates, 'id = :id', ['id' => (int) $group['id']]);
        return array_merge($group, $updates);
    }

    public function assertCanPost(array $account, array $group): array
    {
        if ($this->hasFreshAllowedPermission($group)) {
            return $group;
        }

        $group = $this->refresh($account, $group);
        if (!(bool) ($group['can_post'] ?? false)) {
            throw new \RuntimeException(
                (string) ($group['permission_reason'] ?? 'Account hiện không có quyền đăng vào đích Telegram này.')
            );
        }

        return $group;
    }

    public function recordSendFailure(array $group, \Throwable $exception): void
    {
        $groupId = (int) ($group['id'] ?? 0);
        if ($groupId <= 0) {
            return;
        }

        $normalized = strtoupper($exception->getMessage());
        $mapped = null;

        if (str_contains($normalized, 'TOPIC_CLOSED')) {
            $mapped = ['topic_closed', 'Topic này đang đóng trên Telegram.'];
        } elseif (str_contains($normalized, 'TOPIC_DELETED')) {
            $mapped = ['unavailable', 'Topic này đã bị xóa trên Telegram.'];
        } elseif (str_contains($normalized, 'CHAT_WRITE_FORBIDDEN') || str_contains($normalized, 'USER_BANNED_IN_CHANNEL')) {
            $mapped = ['permission_denied', 'Telegram từ chối quyền đăng của account vào đích này.'];
        } elseif (
            str_contains($normalized, 'CHANNEL_PRIVATE')
            || str_contains($normalized, 'PEER_ID_INVALID')
            || str_contains($normalized, 'CHANNEL_INVALID')
            || str_contains($normalized, 'CHAT_ID_INVALID')
        ) {
            $mapped = ['unavailable', 'Không còn truy cập được nhóm, kênh hoặc topic này.'];
        }

        if ($mapped === null) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('telegram_groups', [
            'can_post' => 0,
            'permission_status' => $mapped[0],
            'permission_reason' => $mapped[1],
            'permission_checked_at' => $now,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $groupId]);
    }

    private function hasFreshAllowedPermission(array $group): bool
    {
        if (!(bool) ($group['can_post'] ?? false)) {
            return false;
        }

        if ((string) ($group['permission_status'] ?? 'unknown') !== 'allowed') {
            return false;
        }

        $checkedAt = trim((string) ($group['permission_checked_at'] ?? ''));
        if ($checkedAt === '') {
            return false;
        }

        $ttlMinutes = max(0, (int) config('safety.posting_permission_cache_minutes', 30));
        if ($ttlMinutes === 0) {
            return false;
        }

        $timestamp = strtotime($checkedAt . ' UTC');
        if ($timestamp === false) {
            return false;
        }

        return (time() - $timestamp) <= ($ttlMinutes * 60);
    }
}
