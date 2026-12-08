<section class="stack page-shell page-notifications">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy"><div class="tc-eyebrow"><span></span>Trung tâm cảnh báo</div><h1>Thông báo</h1><p>Cảnh báo Telegram, circuit breaker và các sự kiện an toàn cần chú ý.</p></div>
        <form method="post" action="<?= e(url('/notifications/read-all')) ?>" data-ajax-form>
            <?= csrf_field() ?>
            <button class="button secondary" type="submit">Đánh dấu tất cả đã đọc</button>
        </form>
    </header>

    <section class="panel tc-list-panel">
        <div class="panel-header"><div><div class="tc-section-eyebrow">Notifications</div><h2 class="panel-title">Thông báo gần đây</h2></div></div>
        <div class="list tc-notification-list">
            <?php foreach ($notifications as $notification): ?>
                <?php
                $severity = (string) ($notification['severity'] ?? 'warning');
                $badge = match ($severity) {
                    'critical' => 'danger',
                    'success' => 'success',
                    'info' => 'info',
                    default => 'warning',
                };
                $severityLabel = match ($severity) {
                    'critical' => 'Khẩn cấp',
                    'success' => 'Thành công',
                    'info' => 'Thông tin',
                    default => 'Cảnh báo',
                };
                $isUnread = empty($notification['read_at']);
                $isBillingNotification = str_starts_with((string) ($notification['type'] ?? ''), 'billing_');
                $messageText = $isBillingNotification
                    ? (string) $notification['message']
                    : dispatch_error_message((string) $notification['message']);
                ?>
                <article class="list-item tc-notification-row <?= $isUnread ? 'is-unread' : '' ?>">
                    <div class="builder-block-head">
                        <div>
                            <span class="badge <?= e($badge) ?>"><?= e($severityLabel) ?></span>
                            <?php if ($isUnread): ?><span class="badge info">Chưa đọc</span><?php endif; ?>
                            <strong style="margin-left:8px;"><?= e((string) $notification['title']) ?></strong>
                        </div>
                        <span class="small muted"><?= e(fmt_datetime((string) $notification['created_at'])) ?></span>
                    </div>
                    <div style="margin-top:8px;"><?= e($messageText) ?></div>
                    <?php if (!empty($notification['account_name'])): ?>
                        <div class="small muted" style="margin-top:6px;">Account: <?= e((string) $notification['account_name']) ?></div>
                    <?php endif; ?>
                    <?php if ($isUnread): ?>
                        <form method="post" action="<?= e(url('/notifications/read')) ?>" data-ajax-form style="margin-top:10px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="notification_id" value="<?= e((string) $notification['id']) ?>">
                            <button class="button secondary sm" type="submit">Đánh dấu đã đọc</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if ($notifications === []): ?><div class="muted">Chưa có thông báo.</div><?php endif; ?>
        </div>
    </section>

    <?php $perPageOptions = [10, 15, 20, 30, 50]; ?>
    <?php require base_path('views/partials/pagination.php'); ?>
</section>
