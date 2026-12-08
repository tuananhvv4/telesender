<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class NotificationService
{
    public function __construct(private readonly Database $db)
    {
    }

    public function notifyTelegramRestriction(
        array $account,
        string $code,
        string $message,
        string $retryAt,
        ?int $dispatchLogId = null
    ): void {
        $accountId = (int) ($account['telegram_account_id'] ?? $account['id']);
        $accountName = (string) ($account['account_name'] ?? $account['name'] ?? ('Account #' . $accountId));
        $ownerId = (int) $account['user_id'];
        $recipients = [$ownerId];
        $superAdmins = $this->db->fetchAll(
            'SELECT id, role FROM users WHERE role = :role AND status = :status',
            ['role' => 'super_admin', 'status' => 'active']
        );
        foreach ($superAdmins as $superAdmin) {
            $recipients[] = (int) $superAdmin['id'];
        }
        $recipients = array_values(array_unique($recipients));

        $bucket = substr($retryAt !== '' ? $retryAt : gmdate('Y-m-d H:i'), 0, 16);
        $severity = $code === 'telegram_peer_flood' ? 'critical' : 'warning';
        $title = $code === 'telegram_peer_flood'
            ? 'Telegram cảnh báo PEER_FLOOD'
            : 'Telegram đang giới hạn account';

        foreach ($recipients as $recipientId) {
            $recipient = $this->db->fetch(
                'SELECT role FROM users WHERE id = :id LIMIT 1',
                ['id' => $recipientId]
            ) ?? [];
            $visibleMessage = (string) ($recipient['role'] ?? '') === 'super_admin'
                ? $message
                : dispatch_error_message($message, false);
            $dedupeKey = hash('sha256', implode('|', [$accountId, $code, $bucket]));
            $this->db->query(
                'INSERT IGNORE INTO user_notifications
                    (user_id, type, title, message, severity, telegram_account_id, dispatch_log_id, dedupe_key, metadata_json, read_at, created_at)
                 VALUES
                    (:user_id, :type, :title, :message, :severity, :account_id, :dispatch_log_id, :dedupe_key, :metadata_json, NULL, UTC_TIMESTAMP())',
                [
                    'user_id' => $recipientId,
                    'type' => $code,
                    'title' => $title . ': ' . $accountName,
                    'message' => $visibleMessage,
                    'severity' => $severity,
                    'account_id' => $accountId,
                    'dispatch_log_id' => $dispatchLogId,
                    'dedupe_key' => $dedupeKey,
                    'metadata_json' => json_encode([
                        'retry_at' => $retryAt,
                        'safety_mode' => (string) ($account['safety_mode'] ?? AccountSafetyPolicyService::MODE_SAFE),
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
        }
    }

    public function cleanupExpired(int $days = 30): void
    {
        $this->db->query(
            'DELETE FROM user_notifications WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . max(1, $days) . ' DAY)'
        );
    }

    public function notifyPaymentSuccess(array $user, array $order, array $calcResult): void
    {
        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $orderCode = (string) ($order['order_code'] ?? '');
        $planName = (string) ($order['plan_name_snapshot'] ?? ($calcResult['new_plan_name'] ?? 'Gói dịch vụ'));
        $amountLabel = fmt_vnd((int) ($order['amount_vnd'] ?? 0));
        $expiresLabel = fmt_datetime((string) ($calcResult['new_expires_at'] ?? ''));

        $recipients = [$userId];
        $superAdmins = $this->db->fetchAll(
            'SELECT id FROM users WHERE role = :role AND status = :status',
            ['role' => 'super_admin', 'status' => 'active']
        );
        foreach ($superAdmins as $superAdmin) {
            $recipients[] = (int) $superAdmin['id'];
        }
        $recipients = array_values(array_unique($recipients));

        foreach ($recipients as $recipientId) {
            $isOwner = $recipientId === $userId;
            $title = $isOwner
                ? 'Thanh toán thành công gói ' . $planName
                : sprintf('Admin %s đã thanh toán gói %s', (string) ($user['name'] ?? '#' . $userId), $planName);
            $message = sprintf(
                'Đơn %s (%s) đã được xác nhận. %s Hạn mới: %s.',
                $orderCode,
                $amountLabel,
                (string) ($calcResult['summary_text'] ?? ''),
                $expiresLabel
            );
            $dedupeKey = hash('sha256', implode('|', ['billing_paid', $orderCode, $recipientId]));

            $this->db->query(
                'INSERT IGNORE INTO user_notifications
                    (user_id, type, title, message, severity, telegram_account_id, dispatch_log_id, dedupe_key, metadata_json, read_at, created_at)
                 VALUES
                    (:user_id, :type, :title, :message, :severity, NULL, NULL, :dedupe_key, :metadata_json, NULL, UTC_TIMESTAMP())',
                [
                    'user_id' => $recipientId,
                    'type' => 'billing_payment_paid',
                    'title' => $title,
                    'message' => $message,
                    'severity' => 'success',
                    'dedupe_key' => $dedupeKey,
                    'metadata_json' => json_encode([
                        'order_code' => $orderCode,
                        'amount_vnd' => (int) ($order['amount_vnd'] ?? 0),
                        'new_expires_at' => (string) ($calcResult['new_expires_at'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
        }
    }

    public function notifyPaymentAlert(string $type, string $title, string $message, string $dedupeSeed): void
    {
        $superAdmins = $this->db->fetchAll(
            'SELECT id FROM users WHERE role = :role AND status = :status',
            ['role' => 'super_admin', 'status' => 'active']
        );

        foreach ($superAdmins as $superAdmin) {
            $recipientId = (int) $superAdmin['id'];
            $dedupeKey = hash('sha256', implode('|', [$type, $dedupeSeed, $recipientId]));
            $this->db->query(
                'INSERT IGNORE INTO user_notifications
                    (user_id, type, title, message, severity, telegram_account_id, dispatch_log_id, dedupe_key, metadata_json, read_at, created_at)
                 VALUES
                    (:user_id, :type, :title, :message, :severity, NULL, NULL, :dedupe_key, NULL, NULL, UTC_TIMESTAMP())',
                [
                    'user_id' => $recipientId,
                    'type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'severity' => 'warning',
                    'dedupe_key' => $dedupeKey,
                ]
            );
        }
    }
}
