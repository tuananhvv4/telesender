<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class DispatchLog extends Model
{
    protected string $table = 'dispatch_logs';
    protected array $fillable = [
        'user_id',
        'schedule_job_id',
        'telegram_account_id',
        'telegram_group_id',
        'message_template_id',
        'template_name_snapshot',
        'message_body_snapshot',
        'parse_mode_snapshot',
        'label_id',
        'request_id',
        'status',
        'safety_mode_snapshot',
        'safety_override_used',
        'safety_usage_snapshot_json',
        'message_preview',
        'response_payload',
        'error_message',
        'sent_at',
        'created_at',
    ];

    public function recentForUser(int $userId, int $limit = 50): array
    {
        $logs = $this->db()->fetchAll(
            "SELECT dl.*, ta.name AS account_name, tg.title AS group_title,
                    COALESCE(mt.name, dl.template_name_snapshot) AS template_name,
                    COALESCE(dl.message_body_snapshot, dl.message_preview) AS rendered_message_body,
                    COALESCE(dl.parse_mode_snapshot, 'HTML') AS message_parse_mode,
                    ml.name AS label_name
                    , tg.topic_id AS target_topic_id, tg.topic_title AS target_topic_title
             FROM dispatch_logs dl
             LEFT JOIN telegram_accounts ta ON ta.id = dl.telegram_account_id
             LEFT JOIN telegram_groups tg ON tg.id = dl.telegram_group_id
             LEFT JOIN message_templates mt ON mt.id = dl.message_template_id
             LEFT JOIN message_labels ml ON ml.id = dl.label_id
             WHERE dl.user_id = :user_id
             ORDER BY dl.id DESC
            LIMIT {$limit}",
            ['user_id' => $userId]
        );

        return array_map(fn (array $log): array => $this->decorateTopicMeta($log), $logs);
    }

    public function paginateForUser(int $userId, int $page = 1, int $perPage = 50, string $query = ''): array
    {
        $bindings = ['user_id' => $userId];
        $searchSql = '';
        $query = trim($query);

        if ($query !== '') {
            $searchValue = '%' . $query . '%';
            for ($i = 1; $i <= 9; $i++) {
                $bindings['search_' . $i] = $searchValue;
            }
            $searchSql = ' AND (
                dl.status LIKE :search_1
                OR dl.request_id LIKE :search_2
                OR dl.message_preview LIKE :search_3
                OR dl.error_message LIKE :search_4
                OR ta.name LIKE :search_5
                OR tg.title LIKE :search_6
                OR mt.name LIKE :search_7
                OR dl.template_name_snapshot LIKE :search_8
                OR ml.name LIKE :search_9
            )';
        }

        $countSql = $query !== ''
            ? 'SELECT COUNT(*) AS aggregate
             FROM dispatch_logs dl
             LEFT JOIN telegram_accounts ta ON ta.id = dl.telegram_account_id
             LEFT JOIN telegram_groups tg ON tg.id = dl.telegram_group_id
             LEFT JOIN message_templates mt ON mt.id = dl.message_template_id
             LEFT JOIN message_labels ml ON ml.id = dl.label_id
             WHERE dl.user_id = :user_id' . $searchSql
            : 'SELECT COUNT(*) AS aggregate FROM dispatch_logs dl WHERE dl.user_id = :user_id';

        $result = $this->paginateQuery(
            $countSql,
            "SELECT dl.*, ta.name AS account_name, tg.title AS group_title,
                    COALESCE(mt.name, dl.template_name_snapshot) AS template_name,
                    COALESCE(dl.message_body_snapshot, dl.message_preview) AS rendered_message_body,
                    COALESCE(dl.parse_mode_snapshot, 'HTML') AS message_parse_mode,
                    ml.name AS label_name
                    , tg.topic_id AS target_topic_id, tg.topic_title AS target_topic_title
             FROM dispatch_logs dl
             LEFT JOIN telegram_accounts ta ON ta.id = dl.telegram_account_id
             LEFT JOIN telegram_groups tg ON tg.id = dl.telegram_group_id
             LEFT JOIN message_templates mt ON mt.id = dl.message_template_id
             LEFT JOIN message_labels ml ON ml.id = dl.label_id
             WHERE dl.user_id = :user_id" . $searchSql . "
             ORDER BY dl.id DESC",
            $bindings,
            $page,
            $perPage
        );

        $result['items'] = array_map(fn (array $log): array => $this->decorateTopicMeta($log), $result['items']);

        return $result;
    }

    private function decorateTopicMeta(array $log): array
    {
        $targetTopicId = isset($log['target_topic_id']) && $log['target_topic_id'] !== null
            ? (int) $log['target_topic_id']
            : null;
        $targetTopicTitle = trim((string) ($log['target_topic_title'] ?? ''));
        $actualTopicId = $this->extractActualTopicId((string) ($log['response_payload'] ?? ''));

        $log['target_topic_label'] = $this->topicLabel($targetTopicId, $targetTopicTitle, true);
        $log['actual_topic_id'] = $actualTopicId;
        $log['actual_topic_label'] = $actualTopicId !== null
            ? $this->topicLabel(
                $actualTopicId,
                $actualTopicId === $targetTopicId ? $targetTopicTitle : '',
                false
            )
            : null;
        $log['topic_mismatch'] = $actualTopicId !== null
            && $targetTopicId !== null
            && $actualTopicId !== $targetTopicId;

        return $log;
    }

    private function extractActualTopicId(string $payload): ?int
    {
        if ($payload === '') {
            return null;
        }

        $decoded = json_decode($payload, true);
        if (!is_array($decoded)) {
            return null;
        }

        $topicId = $decoded['result']['topicId']
            ?? $decoded['topicId']
            ?? null;

        return is_numeric($topicId) ? (int) $topicId : null;
    }

    private function topicLabel(?int $topicId, string $topicTitle = '', bool $allowGeneralFallback = false): string
    {
        if ($topicId === null) {
            return $allowGeneralFallback ? 'General' : 'Không rõ';
        }

        if ($topicId === 1) {
            return 'General';
        }

        $label = $topicTitle !== '' ? $topicTitle : ('Topic #' . $topicId);

        return $label . ' (#' . $topicId . ')';
    }
}
