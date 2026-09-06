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
        $group = $this->refresh($account, $group);
        if (!(bool) ($group['can_post'] ?? false)) {
            throw new \RuntimeException(
                (string) ($group['permission_reason'] ?? 'Account hiện không có quyền đăng vào đích Telegram này.')
            );
        }

        return $group;
    }
}
