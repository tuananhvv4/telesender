<?php

declare(strict_types=1);

$currentVersion = $currentVersion ?? null;
$items = (array) ($items ?? []);
$pendingItems = (array) ($pendingItems ?? []);
$historyItems = (array) ($historyItems ?? []);
$pendingOrderByVersion = (array) ($pendingOrderByVersion ?? []);
$totalCount = (int) ($totalCount ?? count($items));
$executedCount = (int) ($executedCount ?? 0);
$pendingCount = (int) ($pendingCount ?? count($pendingItems));
$progress = (int) ($progress ?? 100);
$statusFilter = (string) ($statusFilter ?? 'all');
$systemEndpoints = (array) ($systemEndpoints ?? []);
$firstPendingVersion = (string) ($pendingItems[0]['version'] ?? '');
?>
<section class="stack page-shell page-admin-migrations">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Database &amp; Schema</div>
            <h1>Quản lý migration</h1>
            <p>Theo dõi phiên bản cơ sở dữ liệu và thực thi trực tiếp các migration đang chờ ngay trên trang quản trị.</p>
        </div>
        <div class="tc-page-actions">
            <?php if ($pendingCount > 0): ?>
                <form
                    method="post"
                    action="<?= e(url('/admin/migrations/run')) ?>"
                    data-ajax-form
                    data-ajax-confirm-title="Chạy tất cả migration đang chờ?"
                    data-ajax-confirm-message="Hệ thống sẽ thực thi tuần tự <?= e((string) $pendingCount) ?> migration đang chờ (bắt đầu từ v<?= e($firstPendingVersion) ?>). Bạn có chắc chắn muốn tiếp tục?"
                    data-ajax-confirm-text="Chạy ngay"
                    data-ajax-confirm-class="primary"
                >
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="/admin/migrations">
                    <button class="button primary" type="submit" data-loading-text="Đang chạy...">Chạy tất cả chờ (<?= e((string) $pendingCount) ?>)</button>
                </form>
            <?php endif; ?>
            <a class="button secondary" href="<?= e(url('/admin/migrations')) ?>"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Làm mới</a>
        </div>
    </header>

    <div class="tc-metric-grid tc-metric-grid-4">
        <article class="tc-metric-card">
            <span class="tc-metric-icon blue"><i class="fa-solid fa-code-branch" aria-hidden="true"></i></span>
            <div>
                <strong><?= $currentVersion !== null ? 'v' . e((string) $currentVersion) : 'Chưa có' ?></strong>
                <span>Phiên bản hiện tại</span>
            </div>
        </article>
        <article class="tc-metric-card">
            <span class="tc-metric-icon green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
            <div>
                <strong><?= e((string) $executedCount) ?> / <?= e((string) $totalCount) ?></strong>
                <span>Đã thực thi</span>
            </div>
        </article>
        <article class="tc-metric-card">
            <span class="tc-metric-icon <?= $pendingCount > 0 ? 'orange' : 'cyan' ?>"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            <div>
                <strong><?= e((string) $pendingCount) ?></strong>
                <span>Đang chờ chạy</span>
            </div>
        </article>
        <article class="tc-metric-card">
            <span class="tc-metric-icon cyan"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i></span>
            <div>
                <strong><?= e((string) $progress) ?>%</strong>
                <span>Tiến độ</span>
            </div>
        </article>
    </div>

    <?php if ($pendingCount > 0): ?>
        <section class="panel migration-pending-panel">
            <div class="panel-header">
                <div>
                    <div class="tc-section-eyebrow">Cần thực thi</div>
                    <h2 class="panel-title">Migration đang chờ chạy (<?= e((string) $pendingCount) ?>)</h2>
                    <p class="panel-copy">Các migration được thực thi tuần tự theo thứ tự phiên bản tăng dần để đảm bảo toàn vẹn schema.</p>
                </div>
            </div>
            <div class="panel-body migration-pending-list">
                <?php foreach ($pendingItems as $pending): ?>
                    <?php
                    $ver = (string) ($pending['version'] ?? '');
                    $name = (string) ($pending['name'] ?? '');
                    $order = (int) ($pendingOrderByVersion[$ver] ?? 1);
                    $confirmMessage = $order === 1
                        ? "Hệ thống sẽ chạy migration v{$ver} ({$name}). Tiếp tục?"
                        : "Hệ thống sẽ chạy tuần tự {$order} migration đang chờ từ v{$firstPendingVersion} đến v{$ver} ({$name}). Tiếp tục?";
                    $buttonLabel = $order === 1 ? 'Chạy v' . $ver : 'Chạy đến v' . $ver;
                    ?>
                    <article class="migration-pending-item">
                        <div class="dashboard-migration-status warning">
                            <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        </div>
                        <div class="migration-pending-copy">
                            <div>
                                <span class="mono">v<?= e($ver) ?></span>
                                <strong><?= e($name) ?></strong>
                            </div>
                            <small>Chưa thực thi<?= $order > 1 ? ' · Bao gồm các bản chờ trước đó từ v' . e($firstPendingVersion) : '' ?></small>
                        </div>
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
                            <input type="hidden" name="return_to" value="/admin/migrations">
                            <input type="hidden" name="version" value="<?= e($ver) ?>">
                            <button class="button primary sm" type="submit" data-loading-text="Đang chạy..."><?= e($buttonLabel) ?></button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel listing-panel tc-list-panel">
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Lịch sử schema</div>
                <h2 class="panel-title">Danh sách phiên bản</h2>
            </div>
            <nav class="migration-filter-bar" aria-label="Lọc trạng thái migration">
                <a class="migration-filter-pill <?= $statusFilter === 'all' ? 'active' : '' ?>" href="<?= e(url('/admin/migrations?status=all')) ?>">Tất cả (<?= e((string) $totalCount) ?>)</a>
                <a class="migration-filter-pill <?= $statusFilter === 'pending' ? 'active' : '' ?>" href="<?= e(url('/admin/migrations?status=pending')) ?>">Chờ chạy (<?= e((string) $pendingCount) ?>)</a>
                <a class="migration-filter-pill <?= $statusFilter === 'executed' ? 'active' : '' ?>" href="<?= e(url('/admin/migrations?status=executed')) ?>">Đã chạy (<?= e((string) $executedCount) ?>)</a>
            </nav>
        </div>
        <div class="panel-body" style="overflow-x:auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Phiên bản</th>
                        <th>Tên migration</th>
                        <th>Trạng thái</th>
                        <th>Thời gian thực thi</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historyItems as $item): ?>
                        <?php
                        $ver = (string) ($item['version'] ?? '');
                        $name = (string) ($item['name'] ?? '');
                        $executed = !empty($item['executed']);
                        $legacyVersions = (array) ($item['legacy_versions'] ?? []);
                        ?>
                        <tr>
                            <td>
                                <span class="mono">v<?= e($ver) ?></span>
                                <?php if ($legacyVersions !== []): ?>
                                    <div class="small muted mono">legacy: <?= e(implode(', ', $legacyVersions)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e($name) ?></strong></td>
                            <td>
                                <span class="badge <?= $executed ? 'success' : 'warning' ?>"><?= $executed ? 'Đã chạy' : 'Chờ chạy' ?></span>
                            </td>
                            <td><?= !empty($item['executed_at']) ? e(fmt_datetime((string) $item['executed_at'])) : 'Chưa thực thi' ?></td>
                            <td>
                                <?php if ($executed): ?>
                                    <span class="small muted">Đã hoàn tất</span>
                                <?php else: ?>
                                    <?php
                                    $order = (int) ($pendingOrderByVersion[$ver] ?? 1);
                                    $confirmMessage = $order === 1
                                        ? "Hệ thống sẽ chạy migration v{$ver} ({$name}). Tiếp tục?"
                                        : "Hệ thống sẽ chạy tuần tự {$order} migration đang chờ từ v{$firstPendingVersion} đến v{$ver} ({$name}). Tiếp tục?";
                                    $buttonLabel = $order === 1 ? 'Chạy v' . $ver : 'Chạy đến v' . $ver;
                                    ?>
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
                                        <input type="hidden" name="return_to" value="/admin/migrations">
                                        <input type="hidden" name="version" value="<?= e($ver) ?>">
                                        <button class="button primary sm" type="submit" data-loading-text="Đang chạy..."><?= e($buttonLabel) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($historyItems === []): ?>
                        <tr>
                            <td colspan="5">
                                <div class="muted" style="padding:24px;text-align:center;">Không có migration nào khớp với bộ lọc hiện tại.</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Tự động hóa</div>
                <h2 class="panel-title">Endpoint hệ thống (Token)</h2>
            </div>
        </div>
        <div class="panel-body migration-endpoint-grid">
            <article class="dashboard-endpoint-card">
                <span class="dashboard-endpoint-icon"><i class="fa-solid fa-database" aria-hidden="true"></i></span>
                <div>
                    <span class="dashboard-kv-label">Migrate toàn bộ</span>
                    <div class="migration-code-row">
                        <div class="dashboard-code mono"><?= e((string) ($systemEndpoints['migrate_all'] ?? '')) ?></div>
                        <button class="button secondary sm" type="button" data-copy-text="<?= e((string) ($systemEndpoints['migrate_all'] ?? '')) ?>">Sao chép</button>
                    </div>
                </div>
            </article>
            <article class="dashboard-endpoint-card">
                <span class="dashboard-endpoint-icon"><i class="fa-solid fa-code-branch" aria-hidden="true"></i></span>
                <div>
                    <span class="dashboard-kv-label">Migrate theo phiên bản (Base)</span>
                    <div class="migration-code-row">
                        <div class="dashboard-code mono"><?= e((string) ($systemEndpoints['migrate_base'] ?? '')) ?></div>
                        <button class="button secondary sm" type="button" data-copy-text="<?= e((string) ($systemEndpoints['migrate_base'] ?? '')) ?>">Sao chép</button>
                    </div>
                </div>
            </article>
            <article class="dashboard-endpoint-card">
                <span class="dashboard-endpoint-icon"><i class="fa-solid fa-rotate" aria-hidden="true"></i></span>
                <div>
                    <span class="dashboard-kv-label">Cron gửi tin</span>
                    <div class="migration-code-row">
                        <div class="dashboard-code mono"><?= e((string) ($systemEndpoints['cron'] ?? '')) ?></div>
                        <button class="button secondary sm" type="button" data-copy-text="<?= e((string) ($systemEndpoints['cron'] ?? '')) ?>">Sao chép</button>
                    </div>
                </div>
            </article>
        </div>
    </section>
</section>

<script>
document.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-copy-text]') : null;
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    const text = button.getAttribute('data-copy-text') || '';
    if (text === '') {
        return;
    }

    try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(text);
            window.TeleSenderApp?.showToast('success', 'Đã sao chép đường dẫn.');
            return;
        }
    } catch (error) {
        // Fallback below.
    }

    window.TeleSenderApp?.showToast('error', 'Trình duyệt không hỗ trợ sao chép tự động.');
});
</script>
