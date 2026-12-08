<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\PaymentOrder;
use App\Models\SepayTransaction;
use App\Models\SubscriptionPlan;
use App\Services\BillingService;
use App\Services\NotificationService;
use App\Services\UserAccessService;
use Throwable;

class SuperAdminBillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlan $plans = new SubscriptionPlan(),
        private readonly PaymentOrder $orders = new PaymentOrder(),
        private readonly SepayTransaction $transactions = new SepayTransaction()
    ) {
    }

    public function plans(Request $request): void
    {
        $this->render('admin/plans', [
            'title' => 'Quản lý gói dịch vụ',
            'plans' => $this->plans->allOrdered(),
        ]);
    }

    public function storePlan(Request $request): void
    {
        $data = $this->validatedPlanInput($request, '/admin/plans');

        if ($this->plans->findByCode($data['code']) !== null) {
            $this->redirectWith('/admin/plans', error: 'Mã gói này đã tồn tại.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->plans->create(array_merge($data, [
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        $this->redirectWith('/admin/plans', success: 'Đã tạo gói dịch vụ mới.');
    }

    public function updatePlan(Request $request): void
    {
        $planId = (int) $request->input('plan_id', 0);
        $plan = $this->plans->find($planId);
        if ($plan === null) {
            abort404();
        }

        $data = $this->validatedPlanInput($request, '/admin/plans');
        $duplicate = $this->plans->findByCode($data['code']);
        if ($duplicate !== null && (int) $duplicate['id'] !== $planId) {
            $this->redirectWith('/admin/plans', error: 'Mã gói này đã thuộc gói khác.');
        }

        $this->plans->updateById($planId, array_merge($data, [
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]));

        $this->redirectWith('/admin/plans', success: 'Đã cập nhật gói dịch vụ.');
    }

    public function togglePlan(Request $request): void
    {
        $planId = (int) $request->input('plan_id', 0);
        $plan = $this->plans->find($planId);
        if ($plan === null) {
            abort404();
        }

        $isActive = (int) ($plan['is_active'] ?? 0) === 1;
        $this->plans->updateById($planId, [
            'is_active' => $isActive ? 0 : 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->redirectWith(
            '/admin/plans',
            success: $isActive ? 'Đã tạm ẩn gói dịch vụ.' : 'Đã mở bán gói dịch vụ.'
        );
    }

    public function payments(Request $request): void
    {
        $this->orders->expireOverduePending();

        $query = trim((string) $request->query('q', ''));
        $orderStatus = trim((string) $request->query('order_status', ''));
        $txStatus = trim((string) $request->query('tx_status', ''));
        $perPage = pagination_per_page(15, [10, 15, 20, 30, 50]);

        $ordersResult = $this->orders->paginateAll(
            (int) $request->query('page', 1),
            $perPage,
            $query,
            $orderStatus
        );
        $txResult = $this->transactions->paginateRecent(
            (int) $request->query('tx_page', 1),
            $perPage,
            $txStatus
        );

        $this->render('admin/payments', [
            'title' => 'Thanh toán & Đối soát SePay',
            'orders' => $ordersResult['items'],
            'ordersPagination' => $ordersResult['pagination'],
            'transactions' => $txResult['items'],
            'txPagination' => $txResult['pagination'],
            'searchQuery' => $query,
            'orderStatus' => $orderStatus,
            'txStatus' => $txStatus,
        ]);
    }

    public function approveOrderManually(Request $request): void
    {
        $orderId = (int) $request->input('order_id', 0);
        $actorId = (int) auth()->id();

        try {
            $postNotify = app()->db()->transaction(function () use ($orderId, $actorId): array {
                $order = app()->db()->fetch(
                    'SELECT * FROM payment_orders WHERE id = :id LIMIT 1 FOR UPDATE',
                    ['id' => $orderId]
                );
                if ($order === null) {
                    throw new \RuntimeException('Không tìm thấy đơn thanh toán.');
                }
                if ((string) $order['status'] === 'paid') {
                    throw new \RuntimeException('Đơn này đã được thanh toán trước đó.');
                }

                $lockedUser = app()->db()->fetch(
                    'SELECT * FROM users WHERE id = :id LIMIT 1 FOR UPDATE',
                    ['id' => (int) $order['user_id']]
                );
                if ($lockedUser === null) {
                    throw new \RuntimeException('Không tìm thấy tài khoản admin của đơn này.');
                }

                $billing = new BillingService(app()->db());
                $calc = $billing->activateOrderInTransaction(
                    $order,
                    $lockedUser,
                    (int) $order['amount_vnd'],
                    null,
                    $actorId > 0 ? $actorId : null,
                    'manual'
                );

                return [
                    'user' => $lockedUser,
                    'order' => $this->orders->find($orderId) ?? $order,
                    'calc' => $calc,
                ];
            });

            (new NotificationService(app()->db()))->notifyPaymentSuccess(
                $postNotify['user'],
                $postNotify['order'],
                $postNotify['calc']
            );
        } catch (Throwable $exception) {
            $this->redirectWith('/admin/payments', error: $exception->getMessage());
        }

        $this->redirectWith('/admin/payments', success: 'Đã duyệt thủ công và kích hoạt gói cho đơn hàng.');
    }

    private function validatedPlanInput(Request $request, string $redirectPath): array
    {
        $code = strtoupper(trim((string) $request->input('code')));
        $name = trim((string) $request->input('name'));
        $description = trim((string) $request->input('description'));
        $priceVnd = (int) $request->input('price_vnd', 0);
        $durationDays = (int) $request->input('duration_days', 0);
        $sortOrder = (int) $request->input('sort_order', 0);
        $isActive = $request->input('is_active') ? 1 : 0;

        if ($code === '' || preg_match('/^[A-Z0-9_-]{2,60}$/', $code) !== 1) {
            $this->redirectWith($redirectPath, error: 'Mã gói chỉ gồm chữ in hoa, số, dấu gạch ngang/gạch dưới (2-60 ký tự).');
        }

        if ($name === '') {
            $this->redirectWith($redirectPath, error: 'Tên gói không được để trống.');
        }

        if ($priceVnd <= 0) {
            $this->redirectWith($redirectPath, error: 'Giá gói (VND) phải lớn hơn 0.');
        }

        if ($durationDays <= 0) {
            $this->redirectWith($redirectPath, error: 'Thời hạn gói (ngày) phải lớn hơn 0.');
        }

        $access = new UserAccessService(app()->db());
        try {
            $maxAccounts = $access->normalizeLimit($request->input('max_telegram_accounts'));
            $maxSchedules = $access->normalizeLimit($request->input('max_schedule_jobs'));
        } catch (Throwable $exception) {
            $this->redirectWith($redirectPath, error: $exception->getMessage());
        }

        return [
            'code' => $code,
            'name' => $name,
            'description' => $description === '' ? null : $description,
            'price_vnd' => $priceVnd,
            'duration_days' => $durationDays,
            'max_telegram_accounts' => $maxAccounts,
            'max_schedule_jobs' => $maxSchedules,
            'is_active' => $isActive,
            'sort_order' => $sortOrder,
        ];
    }
}
