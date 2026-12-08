<?php
$dashboardStats = (array) ($stats ?? []);
$dashboardLogs = (array) ($recentLogs ?? []);
$dashboardSchedules = (array) ($nextSchedules ?? []);
$allMigrations = (array) ($migrationReport['items'] ?? []);
$pendingMigrations = array_values(array_filter($allMigrations, static fn (array $migration): bool => empty($migration['executed'])));
$executedMigrations = array_values(array_filter($allMigrations, static fn (array $migration): bool => !empty($migration['executed'])));
$completedMigrations = count($executedMigrations);
$totalMigrations = count($allMigrations);
$pendingCount = count($pendingMigrations);
$migrationProgress = $totalMigrations > 0 ? (int) round(($completedMigrations / $totalMigrations) * 100) : 0;
$firstPendingVersion = (string) ($pendingMigrations[0]['version'] ?? '');
$pendingOrderByVersion = [];
foreach ($pendingMigrations as $index => $pendingMigration) {
    $pendingOrderByVersion[(string) ($pendingMigration['version'] ?? '')] = $index + 1;
}
$dashboardMigrations = array_merge($pendingMigrations, array_reverse($executedMigrations));
?>

<section class="stack page-shell page-dashboard">
    <header class="tc-page-intro dashboard-intro">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span><?= !empty($isSuperAdmin) ? 'Trung tâm vận hành' : 'Không gian làm việc Telegram' ?></div>
            <h1><?= !empty($isSuperAdmin) ? 'Bảng điều khiển quản trị' : 'Tổng quan hôm nay' ?></h1>
            <p><?= !empty($isSuperAdmin) ? 'Theo dõi sức khỏe hệ thống, tài nguyên và hoạt động của toàn bộ workspace từ một nơi.' : 'Nắm nhanh trạng thái tài nguyên, lịch sắp chạy và những lần gửi gần nhất của bạn.' ?></p>
        </div>
        <div class="tc-page-actions dashboard-page-actions">
            <?php if (!empty($isSuperAdmin)): ?>
                <a class="button secondary" href="<?= e(url('/admin/workers')) ?>"><i class="fa-solid fa-wave-square" aria-hidden="true"></i> Theo dõi worker</a>
                <a class="button primary" href="<?= e(url('/admin/users')) ?>"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Quản lý admin</a>
            <?php else: ?>
                <a class="button secondary" href="<?= e(url('/schedules')) ?>"><i class="fa-regular fa-calendar-plus" aria-hidden="true"></i> Tạo lịch gửi</a>
                <button class="button primary" type="button" data-quick-send-open><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Gửi nhanh</button>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!empty($isSuperAdmin)): ?>
        <div class="dashboard-metric-grid dashboard-metric-grid-admin" aria-label="Chỉ số quản trị">
            <?php
            $adminMetrics = [
                ['fa-user-shield', 'Tổng admin con', $dashboardStats['admins_total'] ?? 0, ($dashboardStats['admins_active'] ?? 0) . ' đang hoạt động', 'primary'],
                ['fa-circle-check', 'Admin khả dụng', $dashboardStats['admins_active'] ?? 0, 'Gói còn hiệu lực', 'success'],
                ['fa-clock', 'Cần chú ý', ($dashboardStats['admins_expired'] ?? 0) + ($dashboardStats['admins_inactive'] ?? 0), ($dashboardStats['admins_expired'] ?? 0) . ' hết hạn · ' . ($dashboardStats['admins_inactive'] ?? 0) . ' bị khóa', 'danger'],
                ['fa-brands fa-telegram', 'Telegram account', $dashboardStats['accounts'] ?? 0, 'Đang được quản lý', 'telegram'],
                ['fa-people-group', 'Nhóm Telegram', $dashboardStats['groups'] ?? 0, 'Đích gửi đã lưu', ''],
                ['fa-file-lines', 'Mẫu tin nhắn', $dashboardStats['templates'] ?? 0, 'Nội dung sẵn sàng', ''],
                ['fa-calendar-check', 'Lịch gửi', $dashboardStats['schedules'] ?? 0, 'Toàn hệ thống', ''],
            ];
            foreach ($adminMetrics as [$icon, $label, $value, $note, $tone]):
                $iconClass = str_contains($icon, ' ') ? $icon : 'fa-solid ' . $icon;
            ?>
                <article class="dashboard-metric-card <?= $tone !== '' ? 'dashboard-metric-card-' . e($tone) : '' ?>">
                    <span class="dashboard-metric-icon"><i class="<?= e($iconClass) ?>" aria-hidden="true"></i></span>
                    <div class="dashboard-metric-copy"><span><?= e($label) ?></span><strong><?= e((string) $value) ?></strong><small><?= e((string) $note) ?></small></div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="dashboard-layout dashboard-layout-admin">
            <section class="panel dashboard-activity-panel">
                <div class="panel-header dashboard-panel-heading"><div><div class="tc-section-eyebrow">Hoạt động gần đây</div><h2 class="panel-title">Nhật ký gửi tin</h2></div><a class="dashboard-text-link" href="<?= e(url('/logs')) ?>">Xem tất cả <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
                <div class="panel-body dashboard-feed">
                    <?php foreach ($dashboardLogs as $log): ?>
                        <?php $isSuccess = ($log['status'] ?? '') === 'success'; ?>
                        <article class="dashboard-feed-item">
                            <span class="dashboard-feed-icon <?= $isSuccess ? 'success' : 'danger' ?>"><i class="fa-solid <?= $isSuccess ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i></span>
                            <div class="dashboard-feed-copy"><div class="dashboard-feed-title"><strong><?= e($log['template_name'] ?? 'Không xác định') ?></strong><span class="badge <?= $isSuccess ? 'success' : 'danger' ?>"><?= $isSuccess ? 'Thành công' : 'Thất bại' ?></span></div><div class="small muted"><?= e($log['group_title'] ?? 'Nhóm không xác định') ?><?php if (!empty($log['label_name'])): ?> · <?= e($log['label_name']) ?><?php endif; ?></div><?php if (!empty($log['error_message'])): ?><div class="small dashboard-inline-error"><?= e(dispatch_error_message((string) $log['error_message'])) ?></div><?php endif; ?></div>
                            <time class="dashboard-feed-time" datetime="<?= e((string) ($log['sent_at'] ?? '')) ?>"><?= e(fmt_datetime($log['sent_at'])) ?></time>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($dashboardLogs === []): ?><div class="dashboard-empty-state"><span><i class="fa-regular fa-folder-open" aria-hidden="true"></i></span><strong>Chưa có hoạt động gửi tin</strong><p>Nhật ký mới sẽ xuất hiện tại đây.</p></div><?php endif; ?>
                </div>
            </section>

            <aside class="dashboard-side-stack">
                <section class="card dashboard-health-card">
                    <div class="dashboard-card-heading"><div><div class="tc-section-eyebrow">Database</div><h2 class="section-title">Trạng thái migration</h2></div><span class="dashboard-health-score"><?= e((string) $migrationProgress) ?>%</span></div>
                    <div class="dashboard-progress" role="progressbar" aria-label="Tiến độ migration" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string) $migrationProgress) ?>"><span style="width: <?= e((string) $migrationProgress) ?>%"></span></div>
                    <div class="dashboard-health-meta"><span><strong><?= e((string) $completedMigrations) ?></strong> đã chạy</span><span><strong><?= e((string) $pendingCount) ?></strong> chờ chạy</span></div>
                    <div class="dashboard-health-actions">
                        <?php if ($pendingCount > 0): ?>
                            <form
                                method="post"
                                action="<?= e(url('/admin/migrations/run')) ?>"
                                data-ajax-form
                                data-ajax-confirm-title="Chạy tất cả migration đang chờ?"
                                data-ajax-confirm-message="Hệ thống sẽ thực thi tuần tự <?= e((string) $pendingCount) ?> migration đang chờ (bắt đầu từ v<?= e($firstPendingVersion) ?>). Tiếp tục?"
                                data-ajax-confirm-text="Chạy ngay"
                                data-ajax-confirm-class="primary"
                            >
                                <?= csrf_field() ?>
                                <input type="hidden" name="return_to" value="/">
                                <button class="button primary sm" type="submit" data-loading-text="Đang chạy...">Chạy <?= e((string) $pendingCount) ?> migration chờ</button>
                            </form>
                        <?php endif; ?>
                        <a class="button secondary sm" href="<?= e(url('/admin/migrations')) ?>">Quản lý migration</a>
                    </div>
                </section>
                <section class="card dashboard-shortcuts-card"><div class="dashboard-card-heading"><div><div class="tc-section-eyebrow">Truy cập nhanh</div><h2 class="section-title">Công cụ quản trị</h2></div></div><nav class="dashboard-shortcuts" aria-label="Công cụ quản trị"><a href="<?= e(url('/admin/inbox')) ?>"><span><i class="fa-regular fa-comments" aria-hidden="true"></i></span><div><strong>Hội thoại</strong><small>Kiểm tra inbox Telegram</small></div><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><a href="<?= e(url('/admin/safety')) ?>"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span><div><strong>Giám sát an toàn</strong><small>Usage và circuit breaker</small></div><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><a href="<?= e(url('/admin/settings')) ?>"><span><i class="fa-solid fa-sliders" aria-hidden="true"></i></span><div><strong>Cấu hình</strong><small>Thiết lập toàn hệ thống</small></div><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><a href="<?= e(url('/admin/migrations')) ?>"><span><i class="fa-solid fa-database" aria-hidden="true"></i></span><div><strong>Migration</strong><small>Chạy và theo dõi phiên bản DB</small></div><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a></nav></section>
            </aside>
        </div>

        <section class="panel dashboard-system-panel">
            <div class="panel-header dashboard-panel-heading">
                <div><div class="tc-section-eyebrow">Hệ thống</div><h2 class="panel-title">Endpoint và migration</h2></div>
                <div class="dashboard-system-actions">
                    <span class="badge info"><?= e((string) $totalMigrations) ?> phiên bản</span>
                    <?php if ($pendingCount > 0): ?>
                        <form
                            method="post"
                            action="<?= e(url('/admin/migrations/run')) ?>"
                            data-ajax-form
                            data-ajax-confirm-title="Chạy tất cả migration đang chờ?"
                            data-ajax-confirm-message="Hệ thống sẽ thực thi tuần tự <?= e((string) $pendingCount) ?> migration đang chờ (bắt đầu từ v<?= e($firstPendingVersion) ?>). Tiếp tục?"
                            data-ajax-confirm-text="Chạy ngay"
                            data-ajax-confirm-class="primary"
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="return_to" value="/">
                            <button class="button primary sm" type="submit" data-loading-text="Đang chạy...">Chạy chờ (<?= e((string) $pendingCount) ?>)</button>
                        </form>
                    <?php endif; ?>
                    <a class="dashboard-text-link" href="<?= e(url('/admin/migrations')) ?>">Trang migration <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </div>
            </div>
            <div class="dashboard-system-grid">
                <div class="dashboard-endpoint-stack">
                    <article class="dashboard-endpoint-card"><span class="dashboard-endpoint-icon"><i class="fa-solid fa-rotate" aria-hidden="true"></i></span><div><span class="dashboard-kv-label">Cron gửi tin</span><div class="dashboard-code mono"><?= e((string) ($systemEndpoints['cron'] ?? '')) ?></div></div></article>
                    <article class="dashboard-endpoint-card"><span class="dashboard-endpoint-icon"><i class="fa-solid fa-database" aria-hidden="true"></i></span><div><span class="dashboard-kv-label">Migrate base</span><div class="dashboard-code mono"><?= e((string) ($systemEndpoints['migrate_base'] ?? '')) ?></div></div></article>
                </div>
                <div class="dashboard-migration-list dashboard-migration-list-compact" tabindex="0" aria-label="Danh sách migration, có thể cuộn">
                    <?php foreach ($dashboardMigrations as $migration): ?>
                        <?php
                        $migVer = (string) ($migration['version'] ?? '');
                        $migName = (string) ($migration['name'] ?? '');
                        $migExecuted = !empty($migration['executed']);
                        ?>
                        <article class="dashboard-migration-item">
                            <div class="dashboard-migration-status <?= $migExecuted ? 'success' : 'warning' ?>"><i class="fa-solid <?= $migExecuted ? 'fa-check' : 'fa-clock' ?>" aria-hidden="true"></i></div>
                            <div class="dashboard-migration-copy">
                                <div><span class="mono">v<?= e($migVer) ?></span><strong><?= e($migName) ?></strong></div>
                                <small><?= !empty($migration['executed_at']) ? e(fmt_datetime((string) $migration['executed_at'])) : 'Chưa thực thi' ?></small>
                            </div>
                            <?php if ($migExecuted): ?>
                                <span class="badge success">Đã chạy</span>
                            <?php else: ?>
                                <?php
                                $order = (int) ($pendingOrderByVersion[$migVer] ?? 1);
                                $confirmMessage = $order === 1
                                    ? "Hệ thống sẽ chạy migration v{$migVer} ({$migName}). Tiếp tục?"
                                    : "Hệ thống sẽ chạy tuần tự {$order} migration đang chờ từ v{$firstPendingVersion} đến v{$migVer} ({$migName}). Tiếp tục?";
                                $buttonLabel = $order === 1 ? 'Chạy' : 'Chạy đến v' . $migVer;
                                ?>
                                <div class="dashboard-migration-actions">
                                    <span class="badge warning">Chờ chạy</span>
                                    <form
                                        method="post"
                                        action="<?= e(url('/admin/migrations/run')) ?>"
                                        data-ajax-form
                                        data-ajax-confirm-title="Xác nhận chạy migration"
                                        data-ajax-confirm-message="<?= e($confirmMessage) ?>"
                                        data-ajax-confirm-text="Chạy ngay"
                                        data-ajax-confirm-class="primary"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="return_to" value="/">
                                        <input type="hidden" name="version" value="<?= e($migVer) ?>">
                                        <button class="button primary sm" type="submit" data-loading-text="Đang chạy..."><?= e($buttonLabel) ?></button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($dashboardMigrations === []): ?>
                        <div class="dashboard-empty-state compact">Không tìm thấy migration nào.</div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php else: ?>
        <div class="dashboard-metric-grid" aria-label="Tổng quan tài nguyên">
            <?php
            $userMetrics = [
                ['accounts', 'fa-brands fa-telegram', 'Tài khoản', $dashboardStats['accounts'] ?? 0, 'Telegram account'],
                ['groups', 'fa-solid fa-people-group', 'Nhóm', $dashboardStats['groups'] ?? 0, 'Đích gửi đã lưu'],
                ['labels', 'fa-solid fa-tags', 'Nhãn', $dashboardStats['labels'] ?? 0, 'Phân loại nội dung'],
                ['templates', 'fa-regular fa-file-lines', 'Mẫu tin nhắn', $dashboardStats['templates'] ?? 0, 'Nội dung có thể dùng'],
                ['schedules', 'fa-regular fa-calendar-check', 'Lịch gửi', $dashboardStats['schedules'] ?? 0, 'Đã được thiết lập'],
            ];
            foreach ($userMetrics as [$path, $icon, $label, $value, $note]):
            ?>
                <a class="dashboard-metric-card <?= $path === 'accounts' ? 'dashboard-metric-card-telegram' : ($path === 'schedules' ? 'dashboard-metric-card-success' : '') ?>" href="<?= e(url('/' . $path)) ?>"><span class="dashboard-metric-icon"><i class="<?= e($icon) ?>" aria-hidden="true"></i></span><div class="dashboard-metric-copy"><span><?= e($label) ?></span><strong><?= e((string) $value) ?></strong><small><?= e($note) ?></small></div><i class="fa-solid fa-arrow-up-right-from-square dashboard-metric-arrow" aria-hidden="true"></i></a>
            <?php endforeach; ?>
        </div>

        <section class="card dashboard-workflow-card"><div class="dashboard-card-heading"><div><div class="tc-section-eyebrow">Quy trình nhanh</div><h2 class="section-title">Từ kết nối đến gửi tin</h2><p class="section-copy">Các bước chính để chuẩn bị một chiến dịch Telegram hoàn chỉnh.</p></div></div><nav class="dashboard-workflow" aria-label="Quy trình tạo chiến dịch"><a href="<?= e(url('/accounts')) ?>"><span>01</span><i class="fa-brands fa-telegram" aria-hidden="true"></i><strong>Kết nối account</strong><small>Đăng nhập Telegram</small></a><a href="<?= e(url('/groups')) ?>"><span>02</span><i class="fa-solid fa-users" aria-hidden="true"></i><strong>Chọn nhóm</strong><small>Lưu đích gửi</small></a><a href="<?= e(url('/templates')) ?>"><span>03</span><i class="fa-solid fa-pen-nib" aria-hidden="true"></i><strong>Soạn nội dung</strong><small>Tạo mẫu tin nhắn</small></a><a href="<?= e(url('/schedules')) ?>"><span>04</span><i class="fa-regular fa-calendar-days" aria-hidden="true"></i><strong>Lên lịch</strong><small>Thiết lập thời gian</small></a></nav></section>

        <div class="dashboard-layout"><section class="panel dashboard-schedule-panel"><div class="panel-header dashboard-panel-heading"><div><div class="tc-section-eyebrow">Sắp diễn ra</div><h2 class="panel-title">Lịch chạy gần nhất</h2></div><a class="dashboard-text-link" href="<?= e(url('/schedules')) ?>">Quản lý lịch <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="panel-body dashboard-feed"><?php foreach (array_slice($dashboardSchedules, 0, 6) as $schedule): ?><article class="dashboard-feed-item dashboard-schedule-item"><span class="dashboard-feed-icon info"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span><div class="dashboard-feed-copy"><div class="dashboard-feed-title"><strong><?= e($schedule['template_name']) ?></strong></div><div class="small muted"><?= e($schedule['group_title']) ?> · <?= e($schedule['account_name']) ?></div></div><div class="dashboard-schedule-time"><span>Lần chạy tới</span><strong><?= e(fmt_datetime($schedule['next_run_at'])) ?></strong></div></article><?php endforeach; ?><?php if ($dashboardSchedules === []): ?><div class="dashboard-empty-state"><span><i class="fa-regular fa-calendar-plus" aria-hidden="true"></i></span><strong>Chưa có lịch gửi sắp tới</strong><p>Hoàn tất account, nhóm và mẫu tin nhắn để tạo lịch đầu tiên.</p><a class="button secondary sm" href="<?= e(url('/schedules')) ?>">Tạo lịch gửi</a></div><?php endif; ?></div></section>
            <section class="panel dashboard-activity-panel"><div class="panel-header dashboard-panel-heading"><div><div class="tc-section-eyebrow">Hoạt động</div><h2 class="panel-title">Nhật ký gửi gần đây</h2></div><a class="dashboard-text-link" href="<?= e(url('/logs')) ?>">Xem tất cả <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="panel-body dashboard-feed"><?php foreach ($dashboardLogs as $log): ?><?php $isSuccess = ($log['status'] ?? '') === 'success'; ?><article class="dashboard-feed-item"><span class="dashboard-feed-icon <?= $isSuccess ? 'success' : 'danger' ?>"><i class="fa-solid <?= $isSuccess ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i></span><div class="dashboard-feed-copy"><div class="dashboard-feed-title"><strong><?= e($log['template_name'] ?? 'Không xác định') ?></strong><span class="badge <?= $isSuccess ? 'success' : 'danger' ?>"><?= $isSuccess ? 'Thành công' : 'Thất bại' ?></span></div><div class="small muted"><?= e($log['group_title'] ?? 'Nhóm không xác định') ?> · <?= e(fmt_datetime($log['sent_at'])) ?></div><?php if (!empty($log['error_message'])): ?><div class="small dashboard-inline-error"><?= e(dispatch_error_message((string) $log['error_message'])) ?></div><?php endif; ?></div></article><?php endforeach; ?><?php if ($dashboardLogs === []): ?><div class="dashboard-empty-state"><span><i class="fa-regular fa-paper-plane" aria-hidden="true"></i></span><strong>Chưa có lần gửi nào</strong><p>Hoạt động gửi tin mới nhất sẽ hiển thị tại đây.</p></div><?php endif; ?></div></section></div>
    <?php endif; ?>
</section>
