<?php

declare(strict_types=1);

$workerLabels = [
    'telegram_delivery' => 'Gửi tin Telegram',
    'telegram_inbox' => 'Đồng bộ inbox',
];
?>
<section class="stack page-shell page-admin-workers">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Vận hành hệ thống</div>
            <h1>Theo dõi worker</h1>
            <p>Dữ liệu thực tế của cron gửi tin và cron đồng bộ inbox.</p>
        </div>
    </header>

    <?php if (!$workerMonitoringAvailable): ?>
        <div class="log-alert warning">Chưa có bảng theo dõi worker. Hãy chạy migration version 24, sau đó các lượt cron mới sẽ tự xuất hiện tại đây.</div>
    <?php endif; ?>

    <div class="tc-metric-grid tc-metric-grid-4">
        <article class="tc-metric-card"><span class="tc-metric-icon blue"><i class="fa-solid fa-rotate"></i></span><div><strong><?= e((string) ($workerSummary['active_count'] ?? 0)) ?></strong><span>Đang chạy</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon cyan"><i class="fa-regular fa-clock"></i></span><div><strong><?= e((string) ($workerSummary['runs_24h'] ?? 0)) ?></strong><span>Lượt chạy 24 giờ</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon green"><i class="fa-solid fa-circle-check"></i></span><div><strong><?= e(number_format((int) ($workerSummary['success_total'] ?? 0))) ?></strong><span>Thành công (24 giờ)</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon red"><i class="fa-solid fa-triangle-exclamation"></i></span><div><strong><?= e(number_format((int) ($workerSummary['failed_total'] ?? 0))) ?></strong><span>Lỗi ghi nhận (24 giờ)</span></div></article>
    </div>

    <section class="panel listing-panel tc-list-panel">
        <div class="panel-header">
            <div><div class="tc-section-eyebrow">Worker runs</div><h2 class="panel-title">Lượt chạy gần đây</h2><p class="panel-copy">Mới nhất trước · trạng thái “Gián đoạn” là lượt chạy không hoàn tất sau 10 phút.</p></div>
        </div>
        <div class="panel-body" style="overflow-x:auto;">
            <table class="table">
                <thead><tr><th>Worker</th><th>Processed</th><th>Success</th><th>Fail/retry</th><th>Hiệu quả</th><th>Thời lượng</th><th>Bắt đầu</th><th>Trạng thái</th></tr></thead>
                <tbody>
                <?php foreach ($workerRuns as $run): ?>
                    <?php
                    $status = (string) ($run['status'] ?? 'failed');
                    $statusMeta = match ($status) {
                        'success' => ['Thành công', 'success'],
                        'idle' => ['Không có job', 'info'],
                        'running' => ['Đang chạy', 'info'],
                        'partial' => ['Có lỗi', 'warning'],
                        'stale' => ['Gián đoạn', 'danger'],
                        default => ['Thất bại', 'danger'],
                    };
                    $duration = $run['duration_ms'] !== null
                        ? number_format(((int) $run['duration_ms']) / 1000, 2) . ' giây'
                        : '-';
                    $processed = (int) ($run['processed_count'] ?? 0);
                    $success = (int) ($run['success_count'] ?? 0);
                    $effective = $processed > 0 ? number_format($success * 100 / $processed, 1) . '%' : '-';
                    ?>
                    <tr>
                        <td><strong><?= e($workerLabels[(string) $run['worker_type']] ?? (string) $run['worker_type']) ?></strong></td>
                        <td><?= e((string) $processed) ?></td>
                        <td><?= e((string) $success) ?></td>
                        <td><?= e((string) $run['failed_count']) ?> / <?= e((string) $run['retry_count']) ?></td>
                        <td><?= e($effective) ?></td>
                        <td><?= e($duration) ?></td>
                        <td><?= e(fmt_datetime((string) $run['started_at'])) ?></td>
                        <td><span class="badge <?= e($statusMeta[1]) ?>"><?= e($statusMeta[0]) ?></span></td>
                    </tr>
                    <?php if (!empty($run['error_message'])): ?>
                        <tr><td colspan="8"><div class="log-alert danger mono"><?= e((string) $run['error_message']) ?></div></td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($workerRuns === []): ?>
                    <tr><td colspan="8"><div class="muted" style="padding:24px;text-align:center;">Chưa có lượt worker nào được ghi nhận. Dữ liệu sẽ xuất hiện sau lần cron tiếp theo.</div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
