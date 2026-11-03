<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class SavedMessageSnapshot extends Model
{
    protected string $table = 'saved_message_snapshots';

    protected array $fillable = [
        'user_id',
        'telegram_account_id',
        'template_id',
        'telegram_message_id',
        'grouped_id',
        'message_text',
        'entities_json',
        'media_type',
        'media_file_name',
        'media_mime_type',
        'media_size',
        'media_source_json',
        'telegram_created_at',
        'raw_type',
        'created_at',
        'updated_at',
    ];

    public function forTemplates(int $userId, array $templateIds): array
    {
        $templateIds = array_values(array_unique(array_filter(array_map('intval', $templateIds), static fn (int $id): bool => $id > 0)));
        if ($templateIds === []) {
            return [];
        }

        $placeholders = [];
        $bindings = ['user_id' => $userId, 'outer_user_id' => $userId];
        foreach ($templateIds as $index => $templateId) {
            $key = 'template_' . $index;
            $placeholders[] = ':' . $key;
            $bindings[$key] = $templateId;
        }

        $rows = $this->db()->fetchAll(
            'SELECT sms.*
             FROM saved_message_snapshots sms
             INNER JOIN (
                 SELECT template_id, MAX(id) AS latest_id
                 FROM saved_message_snapshots
                 WHERE user_id = :user_id AND template_id IN (' . implode(', ', $placeholders) . ')
                 GROUP BY template_id
             ) latest ON latest.latest_id = sms.id
             WHERE sms.user_id = :outer_user_id',
            $bindings
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['template_id']] = $row;
        }
        return $result;
    }

    public function createFromMessage(int $userId, int $accountId, int $templateId, array $message): int
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->create([
            'user_id' => $userId,
            'telegram_account_id' => $accountId,
            'template_id' => $templateId,
            'telegram_message_id' => (int) ($message['telegram_message_id'] ?? 0),
            'grouped_id' => $message['grouped_id'] ?? null,
            'message_text' => $message['message_text'] ?? null,
            'entities_json' => $this->jsonValue($message['entities'] ?? null),
            'media_type' => $message['media_type'] ?? null,
            'media_file_name' => $message['media_file_name'] ?? null,
            'media_mime_type' => $message['media_mime_type'] ?? null,
            'media_size' => isset($message['media_size']) ? (int) $message['media_size'] : null,
            'media_source_json' => $message['media_source_json'] ?? null,
            'telegram_created_at' => $message['telegram_created_at'] ?? null,
            'raw_type' => $message['raw_type'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function jsonValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            return $value;
        }
        return json_encode($value, JSON_UNESCAPED_UNICODE) ?: null;
    }
}
