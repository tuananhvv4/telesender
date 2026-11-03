<?php

declare(strict_types=1);

use App\Core\Application;
use App\Models\SavedMessageSnapshot;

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
        'name' => 'Saved snapshot smoke test',
        'email' => 'saved-snapshot-' . $suffix . '@example.test',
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
        'name' => 'Saved snapshot account',
        'phone_number' => '+8497' . random_int(1000000, 9999999),
        'session_name' => 'saved_snapshot_' . $suffix,
        'session_status' => 'active',
        'is_active' => 1,
        'is_deleted' => 0,
        'meta_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $templateId = $db->insert('message_templates', [
        'user_id' => $userId,
        'label_id' => null,
        'name' => 'Saved snapshot template',
        'body' => 'Nội dung rút gọn',
        'parse_mode' => 'TEXT',
        'mode' => 'forward',
        'source_account_id' => $accountId,
        'source_message_id' => 987654,
        'source_message_ids_json' => json_encode([987654]),
        'source_preview' => 'Nội dung rút gọn',
        'source_media_type' => 'document',
        'source_message_date' => $now,
        'origin' => 'manual',
        'is_active' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $snapshots = new SavedMessageSnapshot();
    $snapshotId = $snapshots->createFromMessage($userId, $accountId, $templateId, [
        'telegram_message_id' => 987654,
        'grouped_id' => 'album-123',
        'message_text' => "Nội dung đầy đủ\nDòng thứ hai",
        'entities' => [['_' => 'messageEntityBold', 'offset' => 0, 'length' => 8]],
        'media_type' => 'document',
        'media_file_name' => 'bao-gia.pdf',
        'media_mime_type' => 'application/pdf',
        'media_size' => 204800,
        'media_source_json' => json_encode(['id' => 'telegram-reference']),
        'telegram_created_at' => $now,
        'raw_type' => 'message',
    ]);
    $stored = $snapshots->forTemplates($userId, [$templateId]);
    $snapshot = $stored[$templateId] ?? null;

    $assert($snapshotId > 0 && $snapshot !== null, 'Snapshot must be created and found by template.');
    $assert(($snapshot['message_text'] ?? '') === "Nội dung đầy đủ\nDòng thứ hai", 'Snapshot must preserve full message text.');
    $assert(($snapshot['media_file_name'] ?? '') === 'bao-gia.pdf' && (int) ($snapshot['media_size'] ?? 0) === 204800, 'Snapshot must preserve media metadata.');
    $assert(json_decode((string) ($snapshot['entities_json'] ?? ''), true)[0]['_'] === 'messageEntityBold', 'Snapshot must preserve message entities.');

    $db->execute('DELETE FROM message_templates WHERE id = :id', ['id' => $templateId]);
    $assert($snapshots->find($snapshotId) === null, 'Deleting a template must cascade to its saved snapshot.');

    echo "Saved message snapshot smoke test passed.\n";
} finally {
    if ($userId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $userId]);
    }
}
