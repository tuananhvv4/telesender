<?php

declare(strict_types=1);

$orders = $orders ?? [];
$ordersPagination = $ordersPagination ?? [];
$transactions = $transactions ?? [];
$txPagination = $txPagination ?? [];
$searchQuery = (string) ($searchQuery ?? '');
$orderStatus = (string) ($orderStatus ?? '');
$txStatus = (string) ($txStatus ?? '');

$orderBadge = static fn (string $status): array => match ($status) {
    'paid' => ['success', 'Đã thanh toán'],
    'pending' => ['warning', 'Chờ thanh toán'],
    'expired' => ['danger', 'Quá hạn QR'],
    'cancelled' => ['secondary', 'Đã hủy'],
    default => ['secondary', $status],
};

$txBadge = static fn (string $status): array => match ($status) {
    'matched' => ['success', 'Đã khớp'],
    'amount_mismatch' => ['danger', 'Sai số tiền'],
    'unmatched' => ['warning', 'Không khớp đơn'],
    'already_paid' => ['info', 'Đơn đã trả'],
    'cancelled_order' => ['danger', 'Đơn đã hủy'],
    'ignored' => ['secondary', 'Bỏ qua'],
    default => ['danger', $status],
};
?>
<section class="stack page-shell page-admin-payments">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>SePay Reconciliation</div>
            <h1>Thanh toán &amp; Đối soát SePay</h1>
            <p>Theo dõi đơn tự thanh toán của admin con và log webhook nhận từ SePay.</p>
        </div>
    </header>

    <section class="panel tc-list-panel">
        <div class="panel-header">
            <h2 class="panel-title">Đơn thanh toán</h2>
            <form class="toolbar-form" method="get" action="<?= e(url('/admin/payments')) ?>">
                <div class="toolbar-search">
                    <input class="input" type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Tìm mã đơn, tên, email...">
                    <select class="select" name="order_status">
                        <option value="">Tất cả trạng thái</option>
                        <option value="pending" <?= $orderStatus === 'pending' ? 'selected' : '' ?>>Chờ thanh toán</option>
                        <option value="paid" <?= $orderStatus === 'paid' ? 'selected' : '' ?>>Đã thanh toán</option>
                        <option value="expired" <?= $orderStatus === 'expired' ? 'selected' : '' ?>>Quá hạn QR</option>
                        <option value="cancelled" <?= $orderStatus === 'cancelled' ? 'selected' : '' ?>>Đã hủy</option>
                    </select>
                    <button class="button secondary" type="submit">Lọc</button>
                </div>
            </form>
        </div>

        <div class="panel-body admin-user-list">
            <?php foreach ($orders as $order): ?>
                <?php [$badgeCls, $badgeLabel] = $orderBadge((string) ($order['status'] ?? '')); ?>
                <article class="admin-user-card">
                    <div class="admin-user-head">
                        <div class="admin-user-title">
                            <strong><?= e((string) $order['order_code']) ?> · <?= e((string) $order['plan_name_snapshot']) ?></strong>
                            <div class="small muted"><?= e((string) ($order['user_name'] ?? '')) ?> (<?= e((string) ($order['user_email'] ?? '')) ?>)</div>
                        </div>
                        <div class="inline-actions">
                            <span class="badge <?= e($badgeCls) ?>"><?= e($badgeLabel) ?></span>
                            <span class="badge info"><?= e(fmt_vnd((int) $order['amount_vnd'])) ?></span>
                        </div>
                    </div>

                    <div class="small muted" style="margin-top: 8px;">
                        Tạo lúc: <?= e(fmt_datetime((string) $order['created_at'])) ?>
                        · Hết hạn QR: <?= e(fmt_datetime((string) $order['expires_at'])) ?>
                        <?php if (!empty($order['paid_at'])): ?>
                            · Đã trả: <?= e(fmt_datetime((string) $order['paid_at'])) ?> (<?= e(fmt_vnd((int) ($order['paid_amount_vnd'] ?? 0))) ?>)
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($order['proration_summary'])): ?>
                        <div class="small" style="margin-top: 6px;"><?= e((string) $order['proration_summary']) ?></div>
                    <?php endif; ?>

                    <?php if ((string) $order['status'] !== 'paid'): ?>
                        <form method="post" action="<?= e(url('/admin/payments/approve')) ?>" style="margin-top: 10px;" onsubmit="return confirm('Xác nhận duyệt thủ công và kích hoạt gói cho đơn này?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= e((string) $order['id']) ?>">
                            <button class="button secondary sm" type="submit">Duyệt &amp; kích hoạt thủ công</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($orders === []): ?>
                <div class="muted">Chưa có đơn thanh toán nào.</div>
            <?php endif; ?>
        </div>

        <div class="panel-body" style="padding-top: 0;">
            <?php $pagination = $ordersPagination; $perPageOptions = [10, 15, 20, 30, 50]; ?>
            <?php require base_path('views/partials/pagination.php'); ?>
        </div>
    </section>

    <section class="panel tc-list-panel">
        <div class="panel-header">
            <h2 class="panel-title">Nhật ký Webhook SePay</h2>
            <form class="toolbar-form" method="get" action="<?= e(url('/admin/payments')) ?>">
                <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                <input type="hidden" name="order_status" value="<?= e($orderStatus) ?>">
                <div class="toolbar-search">
                    <select class="select" name="tx_status">
                        <option value="">Tất cả kết quả</option>
                        <option value="matched" <?= $txStatus === 'matched' ? 'selected' : '' ?>>Đã khớp</option>
                        <option value="amount_mismatch" <?= $txStatus === 'amount_mismatch' ? 'selected' : '' ?>>Sai số tiền</option>
                        <option value="unmatched" <?= $txStatus === 'unmatched' ? 'selected' : '' ?>>Không khớp đơn</option>
                        <option value="already_paid" <?= $txStatus === 'already_paid' ? 'selected' : '' ?>>Đơn đã trả</option>
                        <option value="ignored" <?= $txStatus === 'ignored' ? 'selected' : '' ?>>Bỏ qua</option>
                    </select>
                    <button class="button secondary" type="submit">Lọc</button>
                </div>
            </form>
        </div>

        <div class="panel-body admin-user-list">
            <?php foreach ($transactions as $tx): ?>
                <?php [$txCls, $txLabel] = $txBadge((string) ($tx['process_status'] ?? '')); ?>
                <article class="list-item">
                    <div class="builder-block-head">
                        <div>
                            <strong>SePay #<?= e((string) $tx['sepay_id']) ?></strong>
                            <span class="muted">· <?= e((string) ($tx['gateway'] ?? 'Bank')) ?> · <?= e((string) ($tx['account_number'] ?? '')) ?></span>
                        </div>
                        <div class="inline-actions">
                            <span class="badge <?= e($txCls) ?>"><?= e($txLabel) ?></span>
                            <span class="badge info"><?= e(fmt_vnd((int) $tx['transfer_amount'])) ?></span>
                        </div>
                    </div>
                    <div class="small" style="margin-top: 6px;">
                        Nội dung: <code><?= e((string) ($tx['content'] ?? '')) ?></code>
                        <?php if (!empty($tx['extracted_code'])): ?>
                            · Mã tách được: <strong><?= e((string) $tx['extracted_code']) ?></strong>
                        <?php endif; ?>
                    </div>
                    <div class="small muted" style="margin-top: 4px;">
                        <?= e((string) ($tx['process_note'] ?? '')) ?>
                        · Nhận lúc <?= e(fmt_datetime((string) $tx['created_at'])) ?>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($transactions === []): ?>
                <div class="muted">Chưa có giao dịch webhook SePay nào được ghi nhận.</div>
            <?php endif; ?>
        </div>
    </section>
</section>
