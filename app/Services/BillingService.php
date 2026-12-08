<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\PaymentOrder;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscriptionAdjustment;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class BillingService
{
    public function __construct(
        private readonly Database $db,
        private readonly SubscriptionPlan $plans = new SubscriptionPlan(),
        private readonly PaymentOrder $orders = new PaymentOrder(),
        private readonly User $users = new User(),
        private readonly UserSubscriptionAdjustment $adjustments = new UserSubscriptionAdjustment()
    ) {
    }

    public function resolvedWebhookApiKey(array $settings): string
    {
        $dbKey = trim((string) ($settings['sepay_webhook_api_key'] ?? ''));
        if ($dbKey !== '') {
            return $dbKey;
        }

        return trim((string) config('services.sepay.webhook_api_key', ''));
    }

    public function isBillingReady(array $settings): bool
    {
        return (string) ($settings['billing_enabled'] ?? '0') === '1'
            && trim((string) ($settings['sepay_bank_code'] ?? '')) !== ''
            && trim((string) ($settings['sepay_account_number'] ?? '')) !== ''
            && $this->resolvedWebhookApiKey($settings) !== '';
    }

    public function canUserSelfPay(array $user): bool
    {
        $access = new UserAccessService($this->db);

        if ($access->isSuperAdmin($user) || !$access->isActive($user)) {
            return false;
        }

        // Unlimited users (subscription_expires_at === null) must not be overwritten by self-service billing.
        return $access->expiresAt($user) !== null;
    }

    public function calculatePlanApplication(
        array $user,
        array $newPlan,
        ?array $oldPlan,
        ?DateTimeImmutable $now = null
    ): array {
        $access = new UserAccessService($this->db);

        if ($access->isSuperAdmin($user)) {
            throw new RuntimeException('Tài khoản Super Admin không áp dụng gia hạn gói.');
        }

        $currentExpires = $access->expiresAt($user);
        if ($currentExpires === null) {
            throw new RuntimeException('Tài khoản đang ở trạng thái không giới hạn, không thể tự thanh toán ghi đè.');
        }

        $newDurationDays = max(1, (int) ($newPlan['duration_days'] ?? 0));
        $newPriceVnd = max(0, (int) ($newPlan['price_vnd'] ?? 0));
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $remainingSeconds = max(0, $currentExpires->getTimestamp() - $now->getTimestamp());
        $newPlanSeconds = $newDurationDays * 86400;

        $oldPlanId = $oldPlan !== null ? (int) ($oldPlan['id'] ?? 0) : 0;
        $newPlanId = (int) ($newPlan['id'] ?? 0);

        if ($remainingSeconds <= 0) {
            $convertedSeconds = 0;
            $nextExpires = $now->modify('+' . $newPlanSeconds . ' seconds');
            $mode = 'new_or_expired';
        } elseif ($oldPlan !== null && $oldPlanId > 0 && $oldPlanId === $newPlanId) {
            $convertedSeconds = $remainingSeconds;
            $nextExpires = $currentExpires->modify('+' . $newPlanSeconds . ' seconds');
            $mode = 'same_plan_renewal';
        } elseif (
            $oldPlan !== null
            && (int) ($oldPlan['price_vnd'] ?? 0) > 0
            && (int) ($oldPlan['duration_days'] ?? 0) > 0
            && $newPriceVnd > 0
        ) {
            $oldDailyRate = (float) $oldPlan['price_vnd'] / (int) $oldPlan['duration_days'];
            $newDailyRate = (float) $newPriceVnd / $newDurationDays;
            $convertedSeconds = (int) round($remainingSeconds * ($oldDailyRate / $newDailyRate));
            $nextExpires = $now->modify('+' . ($convertedSeconds + $newPlanSeconds) . ' seconds');
            $mode = $newDailyRate > $oldDailyRate
                ? 'upgrade'
                : ($newDailyRate < $oldDailyRate ? 'downgrade' : 'switch');
        } else {
            $convertedSeconds = $remainingSeconds;
            $nextExpires = $currentExpires->modify('+' . $newPlanSeconds . ' seconds');
            $mode = 'initial_plan_attach';
        }

        $remainingDaysOld = (int) round($remainingSeconds / 86400);
        $convertedDaysNew = (int) round($convertedSeconds / 86400);
        $effectiveDeltaDays = (int) ceil(($nextExpires->getTimestamp() - max($now->getTimestamp(), $currentExpires->getTimestamp())) / 86400);
        if ($mode === 'downgrade' || $mode === 'upgrade' || $mode === 'switch') {
            $effectiveDeltaDays = (int) round(($nextExpires->getTimestamp() - $currentExpires->getTimestamp()) / 86400);
        }

        $oldPlanName = (string) ($oldPlan['name'] ?? 'Gói hiện tại');
        $newPlanName = (string) ($newPlan['name'] ?? ($newPlan['plan_name_snapshot'] ?? 'Gói mới'));

        $summaryText = match ($mode) {
            'new_or_expired' => sprintf('Kích hoạt gói %s (%d ngày).', $newPlanName, $newDurationDays),
            'same_plan_renewal' => sprintf('Gia hạn gói %s (+%d ngày nối tiếp).', $newPlanName, $newDurationDays),
            'upgrade', 'downgrade', 'switch' => sprintf(
                'Đổi từ %s sang %s: quy đổi %d ngày còn lại thành %d ngày + %d ngày gói mới.',
                $oldPlanName,
                $newPlanName,
                $remainingDaysOld,
                $convertedDaysNew,
                $newDurationDays
            ),
            default => sprintf('Gắn gói %s (+%d ngày nối tiếp %d ngày còn lại).', $newPlanName, $newDurationDays, $remainingDaysOld),
        };

        return [
            'mode' => $mode,
            'previous_expires_at' => $currentExpires->format('Y-m-d H:i:s'),
            'new_expires_at' => $nextExpires->format('Y-m-d H:i:s'),
            'remaining_seconds_old' => $remainingSeconds,
            'converted_seconds_new' => $convertedSeconds,
            'remaining_days_old' => $remainingDaysOld,
            'converted_days_new' => $convertedDaysNew,
            'added_plan_days' => $newDurationDays,
            'effective_delta_days' => $effectiveDeltaDays,
            'old_plan_name' => $oldPlanName,
            'new_plan_name' => $newPlanName,
            'max_telegram_accounts' => $this->nullableInt($newPlan['max_telegram_accounts'] ?? null),
            'max_schedule_jobs' => $this->nullableInt($newPlan['max_schedule_jobs'] ?? null),
            'summary_text' => $summaryText,
        ];
    }

    public function createOrder(array $user, array $plan, array $settings): array
    {
        if (!$this->isBillingReady($settings)) {
            throw new RuntimeException('Hệ thống tự thanh toán chưa được cấu hình đầy đủ.');
        }

        if (!$this->canUserSelfPay($user)) {
            throw new RuntimeException('Tài khoản này không hỗ trợ tự thanh toán gói.');
        }

        if ((int) ($plan['is_active'] ?? 0) !== 1) {
            throw new RuntimeException('Gói dịch vụ này hiện đang tạm ngưng.');
        }

        $priceVnd = (int) ($plan['price_vnd'] ?? 0);
        $durationDays = (int) ($plan['duration_days'] ?? 0);
        if ($priceVnd <= 0 || $durationDays <= 0) {
            throw new RuntimeException('Cấu hình giá hoặc thời hạn gói không hợp lệ.');
        }

        $this->orders->expireOverduePending();

        $userId = (int) $user['id'];
        $planId = (int) $plan['id'];
        $existingPending = $this->orders->findReusablePending($userId, $planId);
        if (
            $existingPending !== null
            && (int) $existingPending['amount_vnd'] === $priceVnd
            && (int) $existingPending['duration_days'] === $durationDays
            && $this->nullableInt($existingPending['max_telegram_accounts'] ?? null) === $this->nullableInt($plan['max_telegram_accounts'] ?? null)
            && $this->nullableInt($existingPending['max_schedule_jobs'] ?? null) === $this->nullableInt($plan['max_schedule_jobs'] ?? null)
        ) {
            return $existingPending;
        }

        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($settings['sepay_order_prefix'] ?? 'TS')));
        if ($prefix === '') {
            $prefix = 'TS';
        }

        $ttlMinutes = max(5, min(1440, (int) ($settings['billing_order_ttl_minutes'] ?? 30)));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiresAt = $now->modify('+' . $ttlMinutes . ' minutes')->format('Y-m-d H:i:s');
        $nowSql = $now->format('Y-m-d H:i:s');

        $orderCode = $this->generateUniqueOrderCode($prefix);

        $orderId = $this->orders->create([
            'order_code' => $orderCode,
            'user_id' => $userId,
            'plan_id' => $planId,
            'plan_name_snapshot' => (string) $plan['name'],
            'amount_vnd' => $priceVnd,
            'duration_days' => $durationDays,
            'max_telegram_accounts' => $this->nullableInt($plan['max_telegram_accounts'] ?? null),
            'max_schedule_jobs' => $this->nullableInt($plan['max_schedule_jobs'] ?? null),
            'status' => 'pending',
            'paid_amount_vnd' => null,
            'paid_at' => null,
            'expires_at' => $expiresAt,
            'sepay_transaction_id' => null,
            'proration_summary' => null,
            'created_at' => $nowSql,
            'updated_at' => $nowSql,
        ]);

        return $this->orders->find($orderId) ?? [];
    }

    public function vietQrUrl(array $order, array $settings): string
    {
        $bank = trim((string) ($settings['sepay_bank_code'] ?? ''));
        $account = trim((string) ($settings['sepay_account_number'] ?? ''));
        $amount = (int) ($order['amount_vnd'] ?? 0);
        $code = (string) ($order['order_code'] ?? '');

        return 'https://qr.sepay.vn/img?' . http_build_query([
            'acc' => $account,
            'bank' => $bank,
            'amount' => $amount,
            'des' => $code,
            'template' => 'compact',
        ]);
    }

    /**
     * Activate a paid order inside an active DB transaction with row locks already acquired on order and user.
     */
    public function activateOrderInTransaction(
        array $order,
        array $lockedUser,
        int $paidAmountVnd,
        ?int $sepayTransactionId = null,
        ?int $actorUserId = null,
        string $source = 'sepay',
        ?DateTimeImmutable $now = null
    ): array {
        $oldPlan = null;
        if (!empty($lockedUser['current_plan_id'])) {
            $oldPlan = $this->plans->find((int) $lockedUser['current_plan_id']);
        }

        $newPlan = null;
        if (!empty($order['plan_id'])) {
            $newPlan = $this->plans->find((int) $order['plan_id']);
        }

        if ($newPlan === null) {
            $newPlan = [
                'id' => $order['plan_id'] ?? 0,
                'name' => $order['plan_name_snapshot'],
                'price_vnd' => $order['amount_vnd'],
                'duration_days' => $order['duration_days'],
                'max_telegram_accounts' => $order['max_telegram_accounts'] ?? null,
                'max_schedule_jobs' => $order['max_schedule_jobs'] ?? null,
            ];
        }

        $calc = $this->calculatePlanApplication($lockedUser, $newPlan, $oldPlan, $now);
        $nowSql = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->users->updateById((int) $lockedUser['id'], [
            'subscription_expires_at' => $calc['new_expires_at'],
            'max_telegram_accounts' => $calc['max_telegram_accounts'],
            'max_schedule_jobs' => $calc['max_schedule_jobs'],
            'current_plan_id' => !empty($order['plan_id']) ? (int) $order['plan_id'] : null,
            'updated_at' => $nowSql,
        ]);

        $this->orders->updateById((int) $order['id'], [
            'status' => 'paid',
            'paid_amount_vnd' => $paidAmountVnd,
            'paid_at' => $nowSql,
            'sepay_transaction_id' => $sepayTransactionId,
            'proration_summary' => $calc['summary_text'],
            'updated_at' => $nowSql,
        ]);

        $this->adjustments->create([
            'target_user_id' => (int) $lockedUser['id'],
            'actor_user_id' => $actorUserId,
            'delta_days' => $calc['effective_delta_days'],
            'previous_expires_at' => $calc['previous_expires_at'],
            'new_expires_at' => $calc['new_expires_at'],
            'note' => sprintf('[%s] %s', (string) $order['order_code'], $calc['summary_text']),
            'source' => $source,
            'payment_order_id' => (int) $order['id'],
            'created_at' => $nowSql,
            'updated_at' => $nowSql,
        ]);

        return $calc;
    }

    private function generateUniqueOrderCode(string $prefix): string
    {
        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix . gmdate('ymd') . strtoupper(bin2hex(random_bytes(3)));
            if ($this->orders->findByCode($candidate) === null) {
                return $candidate;
            }
        }

        return $prefix . gmdate('ymdHis') . strtoupper(bin2hex(random_bytes(2)));
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }
}
