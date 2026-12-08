<?php

declare(strict_types=1);

$user = $user ?? [];
$currentPlan = $currentPlan ?? null;
$plans = $plans ?? [];
$planPreviews = $planPreviews ?? [];
$pendingOrder = $pendingOrder ?? null;
$pendingQrUrl = $pendingQrUrl ?? null;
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
        <?php if ($pendingOrder !== null): ?>
            <section class="panel" id="pending_payment_panel" data-order-code="<?= e((string) $pendingOrder['order_code']) ?>" data-status-url="<?= e(url('/billing/orders/status?code=' . urlencode((string) $pendingOrder['order_code']))) ?>">
                <div class="panel-header">
                    <div>
                        <div class="tc-section-eyebrow">Chờ thanh toán</div>
                        <h2 class="panel-title">Đơn <?= e((string) $pendingOrder['order_code']) ?> · <?= e((string) $pendingOrder['plan_name_snapshot']) ?></h2>
                    </div>
                    <span class="badge warning" id="pending_order_badge">Đang chờ tiền vào</span>
                </div>
                <div class="panel-body">
                    <div class="admin-shell">
                        <div class="admin-main">
                            <div class="list">
                                <div class="list-item">
                                    <strong>Số tiền cần chuyển chính xác</strong>
                                    <div style="font-size: 1.35rem; font-weight: 700; margin-top: 6px;"><?= e(fmt_vnd((int) $pendingOrder['amount_vnd'])) ?></div>
                                    <div class="small muted" style="margin-top: 4px;">Vui lòng chuyển đúng chính xác số tiền trên (không thừa, không thiếu) để hệ thống tự động kích hoạt.</div>
                                </div>
                                <div class="list-item">
                                    <strong>Nội dung chuyển khoản</strong>
                                    <div class="inline-actions" style="margin-top: 8px; justify-content: space-between;">
                                        <code style="font-size: 1.05rem; font-weight: 600;" id="transfer_code_text"><?= e((string) $pendingOrder['order_code']) ?></code>
                                        <button class="button secondary sm" type="button" data-copy-text="<?= e((string) $pendingOrder['order_code']) ?>">Sao chép mã</button>
                                    </div>
                                </div>
                                <div class="list-item">
                                    <strong>Thông tin tài khoản nhận</strong>
                                    <div class="small" style="margin-top: 8px;">
                                        <div>Ngân hàng: <strong><?= e((string) ($settingsMap['sepay_bank_code'] ?? '')) ?></strong></div>
                                        <div>Số tài khoản: <strong><?= e((string) ($settingsMap['sepay_account_number'] ?? '')) ?></strong>
                                            <button class="button secondary sm" type="button" style="margin-left: 6px;" data-copy-text="<?= e((string) ($settingsMap['sepay_account_number'] ?? '')) ?>">Sao chép</button>
                                        </div>
                                        <?php if (!empty($settingsMap['sepay_account_name'])): ?>
                                            <div>Chủ tài khoản: <strong><?= e((string) $settingsMap['sepay_account_name']) ?></strong></div>
                                        <?php endif; ?>
                                        <div class="muted" style="margin-top: 6px;">Mã QR giữ hiệu lực tới <?= e(fmt_datetime((string) $pendingOrder['expires_at'])) ?> (hỗ trợ cả chuyển khoản muộn nếu đúng mã &amp; số tiền).</div>
                                    </div>
                                </div>
                            </div>
                            <div class="actions" style="margin-top: 14px;">
                                <form method="post" action="<?= e(url('/billing/orders/cancel')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="order_id" value="<?= e((string) $pendingOrder['id']) ?>">
                                    <button class="button secondary sm" type="submit">Hủy đơn này</button>
                                </form>
                            </div>
                        </div>

                        <aside class="admin-side">
                            <div class="card" style="text-align: center;">
                                <?php if ($pendingQrUrl !== null): ?>
                                    <img src="<?= e($pendingQrUrl) ?>" alt="VietQR <?= e((string) $pendingOrder['order_code']) ?>" style="max-width: 260px; width: 100%; border-radius: 12px; background: #fff; padding: 8px;">
                                <?php endif; ?>
                                <div class="small muted" style="margin-top: 10px;" id="pending_poll_hint">Trang tự kiểm tra trạng thái thanh toán mỗi 4 giây...</div>
                            </div>
                        </aside>
                    </div>
                </div>
            </section>
        <?php endif; ?>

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

                        <form method="post" action="<?= e(url('/billing/orders')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $planId) ?>">
                            <button class="button primary sm" type="submit">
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

    <section class="panel tc-list-panel">
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Lịch sử</div>
                <h2 class="panel-title">Đơn thanh toán của bạn</h2>
            </div>
        </div>
        <div class="panel-body">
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

<script>
(function () {
    document.querySelectorAll('[data-copy-text]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-copy-text') || '';
            if (!text || !navigator.clipboard) {
                return;
            }
            navigator.clipboard.writeText(text).then(function () {
                var original = button.textContent;
                button.textContent = 'Đã chép';
                setTimeout(function () {
                    button.textContent = original;
                }, 1500);
            });
        });
    });

    var pendingPanel = document.getElementById('pending_payment_panel');
    if (!pendingPanel) {
        return;
    }

    var statusUrl = pendingPanel.getAttribute('data-status-url');
    var badge = document.getElementById('pending_order_badge');
    var hint = document.getElementById('pending_poll_hint');

    var timer = setInterval(function () {
        fetch(statusUrl, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (!data || !data.ok) {
                return;
            }
            if (data.status === 'paid') {
                clearInterval(timer);
                if (badge) {
                    badge.className = 'badge success';
                    badge.textContent = 'Đã thanh toán';
                }
                if (hint) {
                    hint.textContent = 'Thanh toán thành công! Đang chuyển về trang chủ...';
                }
                setTimeout(function () {
                    window.location.href = data.redirect || '/';
                }, 1200);
            } else if (data.status === 'expired' && badge && hint) {
                badge.className = 'badge danger';
                badge.textContent = 'Quá hạn QR';
                hint.textContent = 'Mã QR đã quá hạn giữ. Nếu bạn đã chuyển khoản đúng mã và số tiền, hệ thống vẫn tự kích hoạt khi nhận webhook.';
            }
        })
        .catch(function () {});
    }, 4000);
})();
</script>
