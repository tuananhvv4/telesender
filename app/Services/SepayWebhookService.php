<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\PaymentOrder;
use App\Models\SepayTransaction;
use App\Models\SystemSetting;

class SepayWebhookService
{
    public function __construct(
        private readonly Database $db,
        private readonly SystemSetting $settings = new SystemSetting(),
        private readonly SepayTransaction $transactions = new SepayTransaction(),
        private readonly PaymentOrder $orders = new PaymentOrder(),
        private readonly ?BillingService $billing = null,
        private readonly ?NotificationService $notifications = null
    ) {
    }

    public function verifyAuthorization(Request $request): bool
    {
        $expected = ($this->billing ?? new BillingService($this->db))->resolvedWebhookApiKey($this->settings->resolvedMap());
        if ($expected === '') {
            return false;
        }

        $header = trim((string) $request->header('Authorization', ''));
        if ($header === '' || stripos($header, 'Apikey ') !== 0) {
            return false;
        }

        $provided = trim(substr($header, 7));
        if ($provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    public function extractOrderCode(array $payload, string $prefix = 'TS'): ?string
    {
        $normalizedPrefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $prefix));
        if ($normalizedPrefix === '') {
            $normalizedPrefix = 'TS';
        }

        $code = strtoupper(trim((string) ($payload['code'] ?? '')));
        if ($code !== '' && str_starts_with($code, $normalizedPrefix) && preg_match('/^[A-Z0-9]{6,30}$/', $code) === 1) {
            return $code;
        }

        $content = strtoupper((string) ($payload['content'] ?? ''));
        if ($content === '') {
            return null;
        }

        $quotedPrefix = preg_quote($normalizedPrefix, '/');
        if (preg_match('/\b' . $quotedPrefix . '[0-9]{6}[A-F0-9]{6,10}\b/i', $content, $matches) === 1) {
            return strtoupper($matches[0]);
        }

        if (preg_match('/' . $quotedPrefix . '[0-9]{6}[A-F0-9]{6}/i', $content, $matches) === 1) {
            return strtoupper($matches[0]);
        }

        if (preg_match('/\b' . $quotedPrefix . '[A-Z0-9]{6,20}\b/i', $content, $matches) === 1) {
            return strtoupper($matches[0]);
        }

        return null;
    }

    public function handle(array $payload): array
    {
        $sepayId = trim((string) ($payload['id'] ?? ''));
        if ($sepayId === '') {
            return [
                'http_status' => 400,
                'ok' => false,
                'status' => 'invalid_payload',
                'message' => 'Missing SePay transaction id.',
            ];
        }

        $existing = $this->transactions->findBySepayId($sepayId);
        if ($existing !== null) {
            return [
                'http_status' => 200,
                'ok' => true,
                'status' => 'duplicate',
                'duplicate' => true,
                'transaction_id' => (int) $existing['id'],
            ];
        }

        $settingsMap = $this->settings->resolvedMap();
        $configuredAccount = $this->normalizeAccount((string) ($settingsMap['sepay_account_number'] ?? ''));
        $incomingAccount = $this->normalizeAccount((string) ($payload['accountNumber'] ?? ''));
        $transferType = strtolower(trim((string) ($payload['transferType'] ?? '')));
        $transferAmount = (int) round((float) ($payload['transferAmount'] ?? 0));
        $prefix = (string) ($settingsMap['sepay_order_prefix'] ?? 'TS');
        $extractedCode = $this->extractOrderCode($payload, $prefix);

        if ($transferType !== 'in') {
            $txId = $this->recordTransaction($payload, null, $extractedCode, 'ignored', 'Giao dịch không phải tiền vào (' . $transferType . ').');
            return ['http_status' => 200, 'ok' => true, 'status' => 'ignored', 'transaction_id' => $txId];
        }

        if ($configuredAccount !== '' && $incomingAccount !== '' && $configuredAccount !== $incomingAccount) {
            $txId = $this->recordTransaction($payload, null, $extractedCode, 'ignored', 'Số tài khoản nhận không khớp cấu hình.');
            return ['http_status' => 200, 'ok' => true, 'status' => 'ignored', 'transaction_id' => $txId];
        }

        if ($extractedCode === null) {
            $txId = $this->recordTransaction($payload, null, null, 'unmatched', 'Không tìm thấy mã đơn trong nội dung chuyển khoản.');
            return ['http_status' => 200, 'ok' => true, 'status' => 'unmatched', 'transaction_id' => $txId];
        }

        $billing = $this->billing ?? new BillingService($this->db);
        $notifications = $this->notifications ?? new NotificationService($this->db);
        $postCommitNotify = null;

        $outcome = $this->db->transaction(function () use (
            $payload,
            $sepayId,
            $extractedCode,
            $transferAmount,
            $billing,
            &$postCommitNotify
        ): array {
            $order = $this->db->fetch(
                'SELECT * FROM payment_orders WHERE order_code = :order_code LIMIT 1 FOR UPDATE',
                ['order_code' => $extractedCode]
            );

            if ($order === null) {
                $txId = $this->recordTransaction($payload, null, $extractedCode, 'unmatched', 'Không tìm thấy đơn hàng ' . $extractedCode . '.');
                return ['status' => 'unmatched', 'transaction_id' => $txId];
            }

            $orderId = (int) $order['id'];
            $orderStatus = (string) $order['status'];

            if ($orderStatus === 'paid') {
                $txId = $this->recordTransaction($payload, $orderId, $extractedCode, 'already_paid', 'Đơn hàng đã được thanh toán trước đó.');
                return ['status' => 'already_paid', 'transaction_id' => $txId, 'order_id' => $orderId];
            }

            if ($orderStatus === 'cancelled') {
                $txId = $this->recordTransaction($payload, $orderId, $extractedCode, 'cancelled_order', 'Khách chuyển khoản vào đơn đã hủy.');
                $postCommitNotify = [
                    'type' => 'alert',
                    'alert_type' => 'billing_cancelled_order_payment',
                    'title' => 'Nhận tiền cho đơn đã hủy: ' . $extractedCode,
                    'message' => sprintf('SePay #%s nhận %s cho đơn %s nhưng đơn đã bị hủy. Vui lòng kiểm tra đối soát.', $sepayId, fmt_vnd($transferAmount), $extractedCode),
                    'dedupe' => 'cancelled|' . $sepayId,
                ];
                return ['status' => 'cancelled_order', 'transaction_id' => $txId, 'order_id' => $orderId];
            }

            $expectedAmount = (int) $order['amount_vnd'];
            if ($transferAmount !== $expectedAmount) {
                $note = sprintf(
                    'Số tiền nhận (%s) không khớp giá trị đơn (%s).',
                    fmt_vnd($transferAmount),
                    fmt_vnd($expectedAmount)
                );
                $txId = $this->recordTransaction($payload, $orderId, $extractedCode, 'amount_mismatch', $note);
                $postCommitNotify = [
                    'type' => 'alert',
                    'alert_type' => 'billing_amount_mismatch',
                    'title' => 'Sai số tiền thanh toán: ' . $extractedCode,
                    'message' => sprintf('SePay #%s nhận %s cho đơn %s (cần đúng %s). Hệ thống chưa tự kích hoạt gói.', $sepayId, fmt_vnd($transferAmount), $extractedCode, fmt_vnd($expectedAmount)),
                    'dedupe' => 'mismatch|' . $sepayId,
                ];
                return ['status' => 'amount_mismatch', 'transaction_id' => $txId, 'order_id' => $orderId];
            }

            $lockedUser = $this->db->fetch(
                'SELECT * FROM users WHERE id = :id LIMIT 1 FOR UPDATE',
                ['id' => (int) $order['user_id']]
            );

            if ($lockedUser === null) {
                $txId = $this->recordTransaction($payload, $orderId, $extractedCode, 'error', 'Không tìm thấy user của đơn hàng.');
                return ['status' => 'error', 'transaction_id' => $txId, 'order_id' => $orderId];
            }

            $note = $orderStatus === 'expired'
                ? 'Khớp chính xác số tiền (chuyển khoản muộn sau khi đơn hết hạn).'
                : 'Khớp chính xác số tiền.';
            $txId = $this->recordTransaction($payload, $orderId, $extractedCode, 'matched', $note);

            $calc = $billing->activateOrderInTransaction(
                $order,
                $lockedUser,
                $transferAmount,
                $txId,
                null,
                'sepay'
            );

            $postCommitNotify = [
                'type' => 'success',
                'user' => $lockedUser,
                'order' => $this->orders->find($orderId) ?? $order,
                'calc' => $calc,
            ];

            return [
                'status' => 'matched',
                'transaction_id' => $txId,
                'order_id' => $orderId,
                'calc' => $calc,
            ];
        });

        if ($postCommitNotify !== null) {
            if ($postCommitNotify['type'] === 'success') {
                $notifications->notifyPaymentSuccess(
                    $postCommitNotify['user'],
                    $postCommitNotify['order'],
                    $postCommitNotify['calc']
                );
            } elseif ($postCommitNotify['type'] === 'alert') {
                $notifications->notifyPaymentAlert(
                    $postCommitNotify['alert_type'],
                    $postCommitNotify['title'],
                    $postCommitNotify['message'],
                    $postCommitNotify['dedupe']
                );
            }
        }

        return array_merge([
            'http_status' => 200,
            'ok' => true,
        ], $outcome);
    }

    private function recordTransaction(
        array $payload,
        ?int $paymentOrderId,
        ?string $extractedCode,
        string $processStatus,
        string $processNote
    ): int {
        return $this->transactions->create([
            'sepay_id' => trim((string) ($payload['id'] ?? '')),
            'gateway' => $this->nullableString($payload['gateway'] ?? null),
            'account_number' => $this->nullableString($payload['accountNumber'] ?? null),
            'transfer_type' => strtolower(trim((string) ($payload['transferType'] ?? 'unknown'))),
            'transfer_amount' => max(0, (int) round((float) ($payload['transferAmount'] ?? 0))),
            'content' => $this->nullableString($payload['content'] ?? null),
            'extracted_code' => $extractedCode,
            'reference_code' => $this->nullableString($payload['referenceCode'] ?? null),
            'transaction_date' => $this->nullableString($payload['transactionDate'] ?? null),
            'payment_order_id' => $paymentOrderId,
            'process_status' => $processStatus,
            'process_note' => $processNote,
            'raw_payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function normalizeAccount(string $account): string
    {
        return preg_replace('/\s+/', '', trim($account)) ?? '';
    }

    private function nullableString(mixed $value): ?string
    {
        $str = trim((string) ($value ?? ''));
        return $str === '' ? null : $str;
    }
}
