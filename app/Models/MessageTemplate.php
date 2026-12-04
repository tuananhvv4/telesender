<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MessageTemplate extends Model
{
    protected string $table = 'message_templates';
    protected array $fillable = [
        'user_id',
        'label_id',
        'name',
        'body',
        'parse_mode',
        'mode',
        'source_account_id',
        'source_message_id',
        'source_message_ids_json',
        'source_preview',
        'source_media_type',
        'source_message_date',
        'origin',
        'is_active',
        'created_at',
        'updated_at',
    ];

    public function listForUser(int $userId): array
    {
        $items = $this->db()->fetchAll(
            'SELECT mt.*, ml.name AS label_name, ml.color AS label_color
             FROM message_templates mt
             LEFT JOIN message_labels ml ON ml.id = mt.label_id
             WHERE mt.user_id = :user_id
             ORDER BY mt.id DESC',
            ['user_id' => $userId]
        );

        return $this->attachScheduleStats($items);
    }

    public function paginateForUser(int $userId, int $page = 1, int $perPage = 15, string $query = ''): array
    {
        $bindings = ['user_id' => $userId];
        $searchSql = '';
        $query = trim($query);

        if ($query !== '') {
            $searchValue = '%' . $query . '%';
            for ($i = 1; $i <= 5; $i++) {
                $bindings['search_' . $i] = $searchValue;
            }
            $searchSql = ' AND (
                mt.name LIKE :search_1
                OR mt.body LIKE :search_2
                OR mt.parse_mode LIKE :search_3
                OR ml.name LIKE :search_4
                OR ml.slug LIKE :search_5
            )';
        }

        $result = $this->paginateQuery(
            'SELECT COUNT(*) AS aggregate
             FROM message_templates mt
             LEFT JOIN message_labels ml ON ml.id = mt.label_id
             WHERE mt.user_id = :user_id' . $searchSql,
            'SELECT mt.*, ml.name AS label_name, ml.color AS label_color
             FROM message_templates mt
             LEFT JOIN message_labels ml ON ml.id = mt.label_id
             WHERE mt.user_id = :user_id' . $searchSql . '
             ORDER BY mt.id DESC',
            $bindings,
            $page,
            $perPage
        );

        $result['items'] = $this->attachScheduleStats($result['items']);
        return $result;
    }

    private function attachScheduleStats(array $templates): array
    {
        if ($templates === []) {
            return [];
        }

        $templateIds = array_values(array_unique(array_map(
            static fn (array $template): int => (int) $template['id'],
            $templates
        )));
        $placeholders = [];
        $bindings = [];

        foreach ($templateIds as $index => $templateId) {
            $key = 'tpl_' . $index;
            $placeholders[] = ':' . $key;
            $bindings[$key] = $templateId;
        }

        $rows = $this->db()->fetchAll(
            'SELECT
                sj.message_template_id,
                COUNT(*) AS schedules_count,
                COALESCE(SUM(sj.status = \'active\'), 0) AS active_schedules_count,
                COALESCE(SUM(sj.status <> \'active\'), 0) AS inactive_schedules_count
             FROM schedule_jobs sj
             INNER JOIN telegram_accounts ta ON ta.id = sj.telegram_account_id
             WHERE sj.message_template_id IN (' . implode(', ', $placeholders) . ')
               AND ta.is_deleted = 0
             GROUP BY sj.message_template_id',
            $bindings
        );

        $statsByTemplate = [];
        foreach ($rows as $row) {
            $statsByTemplate[(int) $row['message_template_id']] = [
                'schedules_count' => (int) ($row['schedules_count'] ?? 0),
                'active_schedules_count' => (int) ($row['active_schedules_count'] ?? 0),
                'inactive_schedules_count' => (int) ($row['inactive_schedules_count'] ?? 0),
            ];
        }

        foreach ($templates as &$template) {
            $stats = $statsByTemplate[(int) $template['id']] ?? [
                'schedules_count' => 0,
                'active_schedules_count' => 0,
                'inactive_schedules_count' => 0,
            ];
            $template['schedules_count'] = $stats['schedules_count'];
            $template['active_schedules_count'] = $stats['active_schedules_count'];
            $template['inactive_schedules_count'] = $stats['inactive_schedules_count'];
        }
        unset($template);

        return $templates;
    }

    public function countUsingCustomEmojiToken(int $userId, string $slug): int
    {
        $row = $this->db()->fetch(
            'SELECT COUNT(*) AS aggregate
             FROM message_templates
             WHERE user_id = :user_id
               AND body LIKE :token',
            [
                'user_id' => $userId,
                'token' => '%' . '{{ce:' . $slug . '}}' . '%',
            ]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function replaceCustomEmojiToken(int $userId, string $oldSlug, string $newSlug): bool
    {
        return $this->db()->execute(
            'UPDATE message_templates
             SET body = REPLACE(body, :old_token, :new_token),
                 updated_at = :updated_at
             WHERE user_id = :user_id
               AND body LIKE :search_token',
            [
                'old_token' => '{{ce:' . $oldSlug . '}}',
                'new_token' => '{{ce:' . $newSlug . '}}',
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'user_id' => $userId,
                'search_token' => '%' . '{{ce:' . $oldSlug . '}}' . '%',
            ]
        );
    }
}
