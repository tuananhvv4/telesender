<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\PaymentOrder;
use App\Models\SubscriptionPlan;
use App\Models\SystemSetting;
use App\Services\BillingService;
use App\Services\UserAccessService;
use Throwable;

class BillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlan $plans = new SubscriptionPlan(),
        private readonly PaymentOrder $orders = new PaymentOrder(),
        private readonly SystemSetting $settings = new SystemSetting()
    ) {
    }

    public function index(Request $request): void
    {
        $user = auth()->user();
        if ($user === null) {
            redirect('/login');
        }

        $access = new UserAccessService(app()->db());
        if ($access->isSuperAdmin($user)) {
            redirect('/admin/plans');
        }

        $this->orders->expireOverduePending();

        $settingsMap = $this->settings->resolvedMap();
        $billing = new BillingService(app()->db(), $this->plans, $this->orders);
        $billingReady = $billing->isBillingReady($settingsMap);
        $canSelfPay = $billing->canUserSelfPay($user);

        $currentPlan = !empty($user['current_plan_id'])
            ? $this->plans->find((int) $user['current_plan_id'])
            : null;

        $activePlans = $this->plans->activeOrdered();
        $planPreviews = [];
        foreach ($activePlans as $plan) {
            if ($canSelfPay) {
                try {
                    $planPreviews[(int) $plan['id']] = $billing->calculatePlanApplication($user, $plan, $currentPlan);
                } catch (Throwable) {
                    $planPreviews[(int) $plan['id']] = null;
                }
            } else {
                $planPreviews[(int) $plan['id']] = null;
            }
        }

        $history = $this->orders->paginateForUser(
            (int) $user['id'],
            (int) $request->query('page', 1),
            pagination_per_page(10, [10, 15, 20, 30])
        );

        $pendingOrderPayloads = [];
        if ($billingReady) {
            foreach ($history['items'] as $item) {
                if ((string) ($item['status'] ?? '') === 'pending') {
                    $pendingOrderPayloads[(string) $item['order_code']] = $this->serializeOrderForModal($item, $settingsMap, $billing);
                }
            }
            $latestPending = $this->orders->findLatestPendingForUser((int) $user['id']);
            if ($latestPending !== null) {
                $pendingOrderPayloads[(string) $latestPending['order_code']] = $this->serializeOrderForModal($latestPending, $settingsMap, $billing);
            }
        }

        $this->render('billing/index', [
            'title' => 'Gia hạn & Gói dịch vụ',
            'user' => $user,
            'currentPlan' => $currentPlan,
            'plans' => $activePlans,
            'planPreviews' => $planPreviews,
            'pendingOrderPayloads' => $pendingOrderPayloads,
            'settingsMap' => $settingsMap,
            'billingReady' => $billingReady,
            'canSelfPay' => $canSelfPay,
            'orders' => $history['items'],
            'pagination' => $history['pagination'],
            'daysRemaining' => $access->daysRemaining($user),
            'accountLimitLabel' => $access->limitLabel($access->accountLimit($user)),
            'scheduleLimitLabel' => $access->limitLabel($access->scheduleLimit($user)),
        ]);
    }

    public function createOrder(Request $request): void
    {
        $user = auth()->user();
        if ($user === null) {
            if ($request->expectsJson()) {
                $this->jsonError('Vui lòng đăng nhập lại.', status: 401);
            }
            redirect('/login');
        }

        $planId = (int) $request->input('plan_id', 0);
        $plan = $this->plans->find($planId);
        if ($plan === null) {
            if ($request->expectsJson()) {
                $this->jsonError('Không tìm thấy gói dịch vụ đã chọn.', status: 422);
            }
            $this->redirectWith('/billing', error: 'Không tìm thấy gói dịch vụ đã chọn.');
        }

        $settingsMap = $this->settings->resolvedMap();
        $billing = new BillingService(app()->db(), $this->plans, $this->orders);

        try {
            $order = $billing->createOrder($user, $plan, $settingsMap);
        } catch (Throwable $exception) {
            if ($request->expectsJson()) {
                $this->jsonError($exception->getMessage(), status: 422);
            }
            $this->redirectWith('/billing', error: $exception->getMessage());
        }

        if ($request->expectsJson()) {
            $this->jsonSuccess('Đã tạo đơn thanh toán ' . $order['order_code'] . '.', [
                'order' => $this->serializeOrderForModal($order, $settingsMap, $billing),
            ]);
        }

        $this->redirectWith('/billing', success: 'Đã tạo đơn thanh toán ' . $order['order_code'] . '. Vui lòng quét mã QR để hoàn tất.');
    }

    public function orderStatus(Request $request): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->jsonError('Vui lòng đăng nhập lại.', status: 401);
        }

        $code = strtoupper(trim((string) $request->query('code', '')));
        if ($code === '') {
            $this->jsonError('Thiếu mã đơn hàng.', status: 422);
        }

        $this->orders->expireOverduePending();
        $order = $this->orders->findByCodeForUser($code, (int) $user['id']);
        if ($order === null) {
            $this->jsonError('Không tìm thấy đơn hàng.', status: 404);
        }

        $this->jsonSuccess('Đã cập nhật trạng thái đơn hàng.', [
            'order_code' => (string) $order['order_code'],
            'status' => (string) $order['status'],
            'paid_at' => $order['paid_at'],
            'proration_summary' => $order['proration_summary'],
            'redirect' => url('/'),
        ]);
    }

    public function cancelOrder(Request $request): void
    {
        $user = auth()->user();
        if ($user === null) {
            redirect('/login');
        }

        $orderId = (int) $request->input('order_id', 0);
        $order = $this->orders->findForUser($orderId, (int) $user['id']);
        if ($order === null) {
            $this->redirectWith('/billing', error: 'Không tìm thấy đơn hàng.');
        }

        if ((string) $order['status'] !== 'pending') {
            $this->redirectWith('/billing', error: 'Chỉ có thể hủy đơn đang chờ thanh toán.');
        }

        $this->orders->updateById((int) $order['id'], [
            'status' => 'cancelled',
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->redirectWith('/billing', success: 'Đã hủy đơn thanh toán ' . $order['order_code'] . '.');
    }

    private function serializeOrderForModal(array $order, array $settingsMap, BillingService $billing): array
    {
        $orderCode = (string) ($order['order_code'] ?? '');

        return [
            'id' => (int) ($order['id'] ?? 0),
            'plan_id' => (int) ($order['plan_id'] ?? 0),
            'order_code' => $orderCode,
            'plan_name_snapshot' => (string) ($order['plan_name_snapshot'] ?? ''),
            'amount_vnd' => (int) ($order['amount_vnd'] ?? 0),
            'amount_label' => fmt_vnd((int) ($order['amount_vnd'] ?? 0)),
            'expires_at_label' => !empty($order['expires_at']) ? fmt_datetime((string) $order['expires_at']) : '',
            'status' => (string) ($order['status'] ?? 'pending'),
            'qr_url' => $billing->vietQrUrl($order, $settingsMap),
            'status_url' => '/billing/orders/status?code=' . urlencode($orderCode),
            'bank_code' => (string) ($settingsMap['sepay_bank_code'] ?? ''),
            'account_number' => (string) ($settingsMap['sepay_account_number'] ?? ''),
            'account_name' => (string) ($settingsMap['sepay_account_name'] ?? ''),
        ];
    }
}
