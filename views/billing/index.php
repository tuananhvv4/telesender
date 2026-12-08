<?php

declare(strict_types=1);

$user = $user ?? [];
$currentPlan = $currentPlan ?? null;
$plans = $plans ?? [];
$planPreviews = $planPreviews ?? [];
$pendingOrderPayloads = $pendingOrderPayloads ?? [];
$settingsMap = $settingsMap ?? [];
$billingReady = (bool) ($billingReady ?? false);
$canSelfPay = (bool) ($canSelfPay ?? false);
$orders = $orders ?? [];
$daysRemaining = $daysRemaining ?? null;
$accountLimitLabel = (string) ($accountLimitLabel ?? 'Không giới hạn');
$scheduleLimitLabel = (string) ($scheduleLimitLabel ?? 'Không giới hạn');

$orderStatusBadge = static fn (string $status): array => match ($status) {
    'paid' => ['success', 'Đã thanh toán'],
    'pending' => ['warning', 'Chờ chuyển khoản'],
    'expired' => ['danger', 'Quá hạn QR'],
    'cancelled' => ['secondary', 'Đã hủy'],
    default => ['secondary', $status],
};
?>
<section class="stack page-shell page-billing">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Billing</div>
            <h1>Gia hạn &amp; Gói dịch vụ</h1>
            <p>Chủ động chọn gói, quét mã VietQR qua SePay và kích hoạt tự động trong vài giây.</p>
        </div>
    </header>

    <section class="card">
        <h2 class="section-title">Gói hiện tại của bạn</h2>
        <div class="admin-user-stats">
            <div class="admin-mini-stat">
                <span>Gói đang dùng</span>
                <strong><?= e($currentPlan ? (string) $currentPlan['name'] : 'Chưa gắn gói') ?></strong>
            </div>
            <div class="admin-mini-stat">
                <span>Thời hạn còn lại</span>
                <strong>
                    <?php if ($daysRemaining === null): ?>
                        Không giới hạn
                    <?php elseif ((int) $daysRemaining <= 0): ?>
                        Đã hết hạn
                    <?php else: ?>
                        <?= e((string) $daysRemaining) ?> ngày
                    <?php endif; ?>
                </strong>
            </div>
            <div class="admin-mini-stat">
                <span>Hết hạn lúc</span>
                <strong><?= !empty($user['subscription_expires_at']) ? e(fmt_datetime((string) $user['subscription_expires_at'])) : 'Không giới hạn' ?></strong>
            </div>
            <div class="admin-mini-stat">
                <span>Hạn mức hiện tại</span>
                <strong><?= e($accountLimitLabel) ?> TK · <?= e($scheduleLimitLabel) ?> lịch</strong>
            </div>
        </div>
    </section>

    <?php if (!$billingReady): ?>
        <section class="card">
            <div class="badge warning">Tạm ngưng</div>
            <p class="muted" style="margin-top: 10px;">Tính năng tự thanh toán chưa được bật hoặc chưa cấu hình đầy đủ tài khoản nhận tiền. Vui lòng liên hệ quản trị viên để được gia hạn.</p>
        </section>
    <?php elseif (!$canSelfPay): ?>
        <section class="card">
            <div class="badge info">Không áp dụng</div>
            <p class="muted" style="margin-top: 10px;">Tài khoản của bạn hiện đang ở trạng thái không giới hạn thời gian hoặc chưa kích hoạt, không cần tự thanh toán gói.</p>
        </section>
    <?php else: ?>
        <section class="panel tc-list-panel">
            <div class="panel-header">
                <div>
                    <div class="tc-section-eyebrow">Gói dịch vụ</div>
                    <h2 class="panel-title">Chọn gói để gia hạn hoặc chuyển đổi</h2>
                </div>
            </div>
            <div class="panel-body admin-user-list">
                <?php foreach ($plans as $plan): ?>
                    <?php
                    $planId = (int) $plan['id'];
                    $preview = $planPreviews[$planId] ?? null;
                    $isCurrent = $currentPlan !== null && (int) $currentPlan['id'] === $planId;
                    $accLimit = $plan['max_telegram_accounts'] === null ? 'Không giới hạn' : (string) $plan['max_telegram_accounts'];
                    $schLimit = $plan['max_schedule_jobs'] === null ? 'Không giới hạn' : (string) $plan['max_schedule_jobs'];
                    ?>
                    <article class="admin-user-card">
                        <div class="admin-user-head">
                            <div class="admin-user-title">
                                <strong><?= e((string) $plan['name']) ?></strong>
                                <div class="small muted"><?= e((string) ($plan['code'] ?? '')) ?></div>
                            </div>
                            <div class="inline-actions">
                                <?php if ($isCurrent): ?>
                                    <span class="badge info">Đang sử dụng</span>
                                <?php endif; ?>
                                <span class="badge success"><?= e(fmt_vnd((int) $plan['price_vnd'])) ?> / <?= e((string) $plan['duration_days']) ?> ngày</span>
                            </div>
                        </div>

                        <?php if (!empty($plan['description'])): ?>
                            <div class="small muted" style="margin-top: 8px;"><?= nl2br(e((string) $plan['description'])) ?></div>
                        <?php endif; ?>

                        <div class="admin-user-stats">
                            <div class="admin-mini-stat">
                                <span>Thời hạn gói</span>
                                <strong><?= e((string) $plan['duration_days']) ?> ngày</strong>
                            </div>
                            <div class="admin-mini-stat">
                                <span>Tài khoản Telegram</span>
                                <strong><?= e($accLimit) ?></strong>
                            </div>
                            <div class="admin-mini-stat">
                                <span>Lịch gửi tối đa</span>
                                <strong><?= e($schLimit) ?></strong>
                            </div>
                            <div class="admin-mini-stat">
                                <span>Hạn mới dự kiến</span>
                                <strong><?= $preview ? e(fmt_datetime((string) $preview['new_expires_at'])) : '-' ?></strong>
                            </div>
                        </div>

                        <?php if ($preview !== null): ?>
                            <div class="small muted" style="margin-bottom: 12px;"><?= e((string) $preview['summary_text']) ?></div>
                        <?php endif; ?>

                        <form method="post" action="<?= e(url('/billing/orders')) ?>" data-plan-checkout-form data-plan-id="<?= e((string) $planId) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $planId) ?>">
                            <button class="button primary sm" type="submit" data-loading-text="Đang tạo mã QR...">
                                <?= $isCurrent ? 'Gia hạn gói này' : 'Thanh toán gói này' ?>
                            </button>
                        </form>
                    </article>
                <?php endforeach; ?>

                <?php if ($plans === []): ?>
                    <div class="muted">Hiện chưa có gói dịch vụ nào được mở bán.</div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel listing-panel tc-list-panel" data-live-region="billing-history-panel">
        <script type="application/json" data-pending-orders><?= json_encode($pendingOrderPayloads, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Lịch sử</div>
                <h2 class="panel-title">Đơn thanh toán của bạn</h2>
            </div>
        </div>
        <div class="panel-body listing-body">
            <?php if ($orders === []): ?>
                <div class="muted">Chưa có đơn thanh toán nào.</div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($orders as $order): ?>
                        <?php [$badgeCls, $badgeText] = $orderStatusBadge((string) ($order['status'] ?? '')); ?>
                        <article class="list-item">
                            <div class="builder-block-head">
                                <div>
                                    <strong><?= e((string) $order['order_code']) ?></strong>
                                    <span class="muted">· <?= e((string) $order['plan_name_snapshot']) ?></span>
                                </div>
                                <span class="badge <?= e($badgeCls) ?>"><?= e($badgeText) ?></span>
                            </div>
                            <div class="small muted" style="margin-top: 6px;">
                                Số tiền: <strong><?= e(fmt_vnd((int) $order['amount_vnd'])) ?></strong>
                                · Tạo lúc <?= e(fmt_datetime((string) $order['created_at'])) ?>
                                <?php if (!empty($order['paid_at'])): ?>
                                    · Thanh toán lúc <?= e(fmt_datetime((string) $order['paid_at'])) ?>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($order['proration_summary'])): ?>
                                <div class="small" style="margin-top: 6px;"><?= e((string) $order['proration_summary']) ?></div>
                            <?php endif; ?>
                            <?php if ((string) ($order['status'] ?? '') === 'pending' && $billingReady): ?>
                                <div class="inline-actions" style="margin-top: 10px;">
                                    <button class="button secondary sm" type="button" data-open-payment-order="<?= e((string) $order['order_code']) ?>">Xem mã QR</button>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="panel-body" style="padding-top: 0;">
            <?php $perPageOptions = [10, 15, 20, 30]; ?>
            <?php require base_path('views/partials/pagination.php'); ?>
        </div>
    </section>
</section>

<template id="billing_payment_modal_template">
    <div class="stack" data-payment-modal-root>
        <div class="admin-shell" style="gap: 16px;">
            <div class="admin-main">
                <div class="list">
                    <div class="list-item">
                        <strong>Số tiền cần chuyển chính xác</strong>
                        <div style="font-size: 1.35rem; font-weight: 700; margin-top: 6px;" data-modal-amount>-</div>
                        <div class="small muted" style="margin-top: 4px;">Vui lòng chuyển đúng chính xác số tiền trên (không thừa, không thiếu) để hệ thống tự động kích hoạt.</div>
                    </div>
                    <div class="list-item">
                        <strong>Nội dung chuyển khoản</strong>
                        <div class="inline-actions" style="margin-top: 8px; justify-content: space-between;">
                            <code style="font-size: 1.05rem; font-weight: 600;" data-modal-order-code>-</code>
                            <button class="button secondary sm" type="button" data-copy-btn="code">Sao chép mã</button>
                        </div>
                    </div>
                    <div class="list-item">
                        <strong>Thông tin tài khoản nhận</strong>
                        <div class="small" style="margin-top: 8px;">
                            <div>Ngân hàng: <strong data-modal-bank>-</strong></div>
                            <div>Số tài khoản: <strong data-modal-account>-</strong>
                                <button class="button secondary sm" type="button" style="margin-left: 6px;" data-copy-btn="account">Sao chép</button>
                            </div>
                            <div data-modal-account-name-row hidden>Chủ tài khoản: <strong data-modal-account-name>-</strong></div>
                            <div class="muted" style="margin-top: 6px;">Mã QR giữ hiệu lực tới <span data-modal-expires>-</span> (hỗ trợ cả chuyển khoản muộn nếu đúng mã &amp; số tiền).</div>
                        </div>
                    </div>
                </div>
                <div class="inline-actions" style="margin-top: 14px;">
                    <form method="post" action="<?= e(url('/billing/orders/cancel')) ?>" data-modal-cancel-form>
                        <?= csrf_field() ?>
                        <input type="hidden" name="order_id" value="" data-modal-order-id>
                        <button class="button secondary sm" type="submit" data-loading-text="Đang hủy...">Hủy đơn này</button>
                    </form>
                    <button class="button secondary sm" type="button" data-crud-modal-close>Đóng</button>
                </div>
            </div>

            <aside class="admin-side">
                <div class="card" style="text-align: center;">
                    <div style="margin-bottom: 10px;">
                        <span class="badge warning" data-modal-status-badge>Đang chờ tiền vào</span>
                    </div>
                    <img src="" alt="VietQR" data-modal-qr-img style="max-width: 240px; width: 100%; border-radius: 12px; background: #fff; padding: 8px;">
                    <div class="small muted" style="margin-top: 10px;" data-modal-poll-hint>Hệ thống tự kiểm tra trạng thái thanh toán mỗi 4 giây...</div>
                </div>
            </aside>
        </div>
    </div>
</template>

<script>
(function () {
    function initBillingModal() {
        const template = document.getElementById('billing_payment_modal_template');
        if (!template || !window.TeleSenderCrudModal || !window.TeleSenderApp) {
            return;
        }

        let pendingOrders = window.TeleSenderApp.readJsonScript('[data-pending-orders]', {}) || {};
        let activePollTimer = null;

        function sameOriginPath(urlValue) {
            try {
                const parsed = new URL(String(urlValue || ''), window.location.origin);
                return parsed.pathname + parsed.search;
            } catch (error) {
                return String(urlValue || '');
            }
        }

        function findPendingOrderForPlan(planId) {
            const targetId = Number(planId || 0);
            if (!targetId) {
                return null;
            }
            const ordersList = Object.values(pendingOrders);
            for (let i = 0; i < ordersList.length; i += 1) {
                const item = ordersList[i];
                if (item && Number(item.plan_id || 0) === targetId && String(item.status || 'pending') === 'pending') {
                    return item;
                }
            }
            return null;
        }

        function stopActivePolling() {
            if (activePollTimer !== null) {
                clearInterval(activePollTimer);
                activePollTimer = null;
            }
        }

        function bindCopyButton(button, getValue) {
            if (!button) {
                return;
            }
            button.addEventListener('click', () => {
                const text = String(getValue() || '');
                if (!text || !navigator.clipboard) {
                    return;
                }
                navigator.clipboard.writeText(text).then(() => {
                    const original = button.textContent;
                    button.textContent = 'Đã chép';
                    setTimeout(() => {
                        button.textContent = original;
                    }, 1500);
                });
            });
        }

        function openPaymentModal(order) {
            if (!order || !order.order_code) {
                return;
            }

            stopActivePolling();

            const fragment = template.content.cloneNode(true);
            const wrapper = document.createElement('div');
            wrapper.appendChild(fragment);

            const root = wrapper.querySelector('[data-payment-modal-root]');
            const amountEl = wrapper.querySelector('[data-modal-amount]');
            const codeEl = wrapper.querySelector('[data-modal-order-code]');
            const bankEl = wrapper.querySelector('[data-modal-bank]');
            const accountEl = wrapper.querySelector('[data-modal-account]');
            const accountNameRow = wrapper.querySelector('[data-modal-account-name-row]');
            const accountNameEl = wrapper.querySelector('[data-modal-account-name]');
            const expiresEl = wrapper.querySelector('[data-modal-expires]');
            const qrImg = wrapper.querySelector('[data-modal-qr-img]');
            const orderIdInput = wrapper.querySelector('[data-modal-order-id]');
            const cancelForm = wrapper.querySelector('[data-modal-cancel-form]');
            const statusBadge = wrapper.querySelector('[data-modal-status-badge]');
            const pollHint = wrapper.querySelector('[data-modal-poll-hint]');

            if (amountEl) amountEl.textContent = order.amount_label || '';
            if (codeEl) codeEl.textContent = order.order_code || '';
            if (bankEl) bankEl.textContent = order.bank_code || '';
            if (accountEl) accountEl.textContent = order.account_number || '';
            if (accountNameRow && accountNameEl) {
                if (order.account_name) {
                    accountNameEl.textContent = order.account_name;
                    accountNameRow.hidden = false;
                } else {
                    accountNameRow.hidden = true;
                }
            }
            if (expiresEl) expiresEl.textContent = order.expires_at_label || '';
            if (qrImg) {
                qrImg.src = order.qr_url || '';
                qrImg.alt = 'VietQR ' + order.order_code;
            }
            if (orderIdInput) orderIdInput.value = String(order.id || '');

            bindCopyButton(wrapper.querySelector('[data-copy-btn="code"]'), () => order.order_code);
            bindCopyButton(wrapper.querySelector('[data-copy-btn="account"]'), () => order.account_number);

            if (cancelForm) {
                cancelForm.action = sameOriginPath(cancelForm.getAttribute('action') || '/billing/orders/cancel');
                cancelForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    stopActivePolling();
                    await window.TeleSenderApp.submitAjaxForm(cancelForm, {
                        closeCrudModalOnSuccess: true,
                        refreshRegionsOnSuccess: ['[data-live-region="billing-history-panel"]'],
                        onSuccess: () => {
                            delete pendingOrders[String(order.order_code)];
                        },
                    });
                });
            }

            window.TeleSenderCrudModal.open({
                title: 'Thanh toán đơn ' + order.order_code,
                description: order.plan_name_snapshot || 'Quét mã VietQR để thanh toán tự động',
                size: 'lg',
                content: wrapper,
            });

            if (order.status_url && root) {
                const statusEndpoint = sameOriginPath(order.status_url);
                activePollTimer = setInterval(() => {
                    if (!document.body.contains(root)) {
                        stopActivePolling();
                        return;
                    }
                    window.TeleSenderApp.fetchJson(statusEndpoint, {
                        method: 'GET',
                    })
                    .then((data) => {
                        if (!data || !data.ok) {
                            return;
                        }
                        if (data.status === 'paid') {
                            stopActivePolling();
                            if (statusBadge) {
                                statusBadge.className = 'badge success';
                                statusBadge.textContent = 'Đã thanh toán';
                            }
                            if (pollHint) {
                                pollHint.textContent = 'Thanh toán thành công! Đang chuyển về trang chủ...';
                            }
                            setTimeout(() => {
                                window.location.href = data.redirect || '/';
                            }, 1200);
                        } else if (data.status === 'expired' && statusBadge && pollHint) {
                            statusBadge.className = 'badge danger';
                            statusBadge.textContent = 'Quá hạn QR';
                            pollHint.textContent = 'Mã QR đã quá hạn giữ. Nếu bạn đã chuyển khoản đúng mã và số tiền, hệ thống vẫn tự kích hoạt khi nhận webhook.';
                        }
                    })
                    .catch(() => {});
                }, 4000);
            }
        }

        document.addEventListener('submit', async (event) => {
            const form = event.target instanceof Element ? event.target.closest('[data-plan-checkout-form]') : null;
            if (!form) {
                return;
            }
            event.preventDefault();

            const existingOrder = findPendingOrderForPlan(form.getAttribute('data-plan-id'));
            if (existingOrder) {
                openPaymentModal(existingOrder);
                return;
            }

            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn ? submitBtn.textContent : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = submitBtn.getAttribute('data-loading-text') || 'Đang tạo đơn...';
            }

            try {
                const data = await window.TeleSenderApp.fetchJson(
                    sameOriginPath(form.getAttribute('action') || '/billing/orders'),
                    {
                        method: 'POST',
                        body: new FormData(form),
                    }
                );

                if (!data || !data.order) {
                    window.TeleSenderApp.showFlash('error', (data && data.message) || 'Không thể tạo đơn thanh toán.');
                    return;
                }

                pendingOrders[String(data.order.order_code)] = data.order;
                openPaymentModal(data.order);

                if (typeof window.TeleSenderApp.refreshRegions === 'function') {
                    window.TeleSenderApp.refreshRegions(['[data-live-region="billing-history-panel"]']);
                }
            } catch (error) {
                window.TeleSenderApp.showFlash('error', (error && error.message) || 'Không thể kết nối máy chủ để tạo đơn thanh toán.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            }
        });

        document.addEventListener('click', (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-open-payment-order]') : null;
            if (!button) {
                return;
            }
            const code = button.getAttribute('data-open-payment-order') || '';
            const order = pendingOrders[code] || null;
            if (!order) {
                window.TeleSenderApp.showFlash('error', 'Không tìm thấy thông tin đơn thanh toán.');
                return;
            }
            openPaymentModal(order);
        });

        document.addEventListener('app:regions:refreshed', () => {
            pendingOrders = window.TeleSenderApp.readJsonScript('[data-pending-orders]', {}) || {};
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBillingModal);
    } else {
        initBillingModal();
    }
})();
</script>
