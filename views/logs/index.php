<?php

declare(strict_types=1);

$canViewTechnicalErrors = user_is_super_admin();
$logPreviewRecords = [];
$logCounts = ['success' => 0, 'warning' => 0, 'error' => 0, 'review' => 0];

foreach ($logs as $log) {
    $logPreviewRecords[(int) $log['id']] = [
        'body' => (string) ($log['rendered_message_body'] ?? $log['message_preview'] ?? ''),
        'parse_mode' => (string) ($log['message_parse_mode'] ?? 'HTML'),
    ];
    $logStatus = (string) ($log['status'] ?? 'failed');
    if ($logStatus === 'success') {
        $logCounts['success']++;
    } elseif (in_array($logStatus, ['processing', 'guarded'], true)) {
        $logCounts['warning']++;
    } else {
        $logCounts['error']++;
    }
    if (!empty($log['safety_override_used']) || $logStatus === 'guarded') {
        $logCounts['review']++;
    }
}
?>
<section class="stack page-shell page-logs">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Truy vết hoạt động</div>
            <h1>Nhật ký gửi tin</h1>
            <p>Theo dõi kết quả gửi, cảnh báo an toàn và ngữ cảnh kỹ thuật của từng hoạt động.</p>
        </div>
    </header>

    <div class="tc-metric-grid tc-metric-grid-4">
        <article class="tc-metric-card"><span class="tc-metric-icon green"><i class="fa-solid fa-circle-check"></i></span><div><strong><?= e((string) $logCounts['success']) ?></strong><span>Thành công</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon amber"><i class="fa-solid fa-triangle-exclamation"></i></span><div><strong><?= e((string) $logCounts['warning']) ?></strong><span>Cảnh báo</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon red"><i class="fa-solid fa-circle-xmark"></i></span><div><strong><?= e((string) $logCounts['error']) ?></strong><span>Thất bại</span></div></article>
        <article class="tc-metric-card"><span class="tc-metric-icon orange"><i class="fa-solid fa-shield-halved"></i></span><div><strong><?= e((string) $logCounts['review']) ?></strong><span>Cần xem lại</span></div></article>
    </div>

    <section class="panel listing-panel tc-list-panel">
        <script type="application/json" data-log-preview-records><?= json_encode($logPreviewRecords, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Audit trail</div>
                <h2 class="panel-title">Hoạt động gần đây</h2>
                <p class="panel-copy">Mới nhất trước · theo múi giờ workspace</p>
            </div>
            <form class="toolbar-form" method="get" action="<?= e(url('/logs')) ?>">
                <?php if ((int) request()->query('per_page', 0) > 0): ?>
                    <input type="hidden" name="per_page" value="<?= e((string) request()->query('per_page')) ?>">
                <?php endif; ?>
                <div class="toolbar-search">
                    <input class="input" type="text" name="q" value="<?= e($searchQuery ?? '') ?>" placeholder="Tìm theo mẫu tin, tài khoản, nhóm, request id, lỗi...">
                    <button class="button secondary" type="submit">Lọc</button>
                    <?php if (($searchQuery ?? '') !== ''): ?>
                        <a class="button secondary" href="<?= e(url('/logs')) ?>">Xóa lọc</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <div class="panel-body logs-feed listing-body tc-log-list">
            <?php foreach ($logs as $log): ?>
                <?php
                $statusLabel = match ((string) $log['status']) {
                    'success' => 'Thành công',
                    'processing' => 'Đang gửi',
                    'guarded' => 'Tạm hoãn',
                    default => 'Thất bại',
                };
                $statusClass = match ((string) $log['status']) {
                    'success' => 'success',
                    'processing' => 'info',
                    'guarded' => 'warning',
                    default => 'danger',
                };
                $messagePreview = trim((string) ($log['message_preview'] ?? ''));
                $templateName = trim((string) ($log['template_name'] ?? ''));
                ?>
                <article class="log-card tc-log-row">
                    <button class="tc-log-summary" type="button" data-log-toggle aria-expanded="false">
                        <span class="tc-log-status-icon <?= e($statusClass) ?>"><i class="fa-solid <?= $statusClass === 'success' ? 'fa-check' : ($statusClass === 'danger' ? 'fa-xmark' : 'fa-triangle-exclamation') ?>" aria-hidden="true"></i></span>
                        <span class="tc-log-summary-main">
                            <span class="tc-log-title-line">
                                <strong><?= e($templateName !== '' ? $templateName : 'Mẫu đã xóa') ?></strong>
                                <span class="badge <?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
                            <?php if (!empty($log['safety_mode_snapshot'])): ?>
                                <span class="badge <?= (string) $log['safety_mode_snapshot'] === 'risk_accepted' ? 'danger' : ((string) $log['safety_mode_snapshot'] === 'elevated' ? 'warning' : 'success') ?>">
                                    <?= e(safety_mode_label((string) $log['safety_mode_snapshot'])) ?>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($log['safety_override_used'])): ?>
                                <span class="badge danger">Đã dùng risk override</span>
                            <?php endif; ?>
                                <?php if (!empty($log['label_name'])): ?><span class="badge info"><?= e($log['label_name']) ?></span><?php endif; ?>
                            </span>
                            <span class="tc-log-message"><?= e(!empty($log['error_message']) ? dispatch_error_message((string) $log['error_message']) : ($messagePreview !== '' ? mb_substr(strip_tags($messagePreview), 0, 150) : 'Hoạt động gửi tin đã được ghi nhận.')) ?></span>
                            <span class="tc-log-meta"><span><i class="fa-regular fa-clock"></i><?= e(fmt_datetime($log['sent_at'])) ?></span><span><i class="fa-regular fa-user"></i><?= e($log['account_name'] ?? 'Không xác định') ?></span><span><i class="fa-solid fa-location-dot"></i><?= e($log['group_title'] ?? 'Không xác định') ?></span></span>
                        </span>
                        <i class="fa-solid fa-chevron-down tc-log-chevron" aria-hidden="true"></i>
                    </button>

                    <div class="tc-log-details" data-log-details hidden>
                        <div class="tc-detail-grid">
                        <section class="tc-detail-card">
                            <div class="log-section-label">Nội dung đã gửi</div>
                            <div class="log-preview" data-log-message-preview="<?= e((string) $log['id']) ?>">
                                <?= nl2br(e($messagePreview !== '' ? strip_tags($messagePreview) : 'Không có nội dung xem trước.')) ?>
                            </div>
                        </section>

                        <section class="tc-detail-card">
                            <div class="log-section-label">Ngữ cảnh gửi</div>
                            <div class="log-kv">
                                <span class="log-kv-label">Tài khoản</span>
                                <strong><?= e($log['account_name'] ?? 'Không xác định') ?></strong>
                            </div>
                            <div class="log-kv">
                                <span class="log-kv-label">Nhóm</span>
                                <span><?= e($log['group_title'] ?? 'Không xác định') ?></span>
                            </div>
                            <div class="log-kv">
                                <span class="log-kv-label">Topic đích</span>
                                <span><?= e($log['target_topic_label'] ?? 'Topic chung') ?></span>
                            </div>
                            <?php if (!empty($log['actual_topic_label'])): ?>
                                <div class="log-kv">
                                <span class="log-kv-label">Topic thực tế</span>
                                <span class="<?= !empty($log['topic_mismatch']) ? 'log-mismatch' : 'log-match' ?>">
                                    <?= e($log['actual_topic_label']) ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        </section>
                        </div>
                        <?php if ($canViewTechnicalErrors): ?>
                            <section class="tc-detail-card tc-log-technical">
                                <div class="log-section-label">Thông tin kỹ thuật</div>
                                <div class="log-kv"><span class="log-kv-label">Request ID</span><span class="mono"><?= e($log['request_id']) ?></span></div>
                                <div class="log-kv"><span class="log-kv-label">Trạng thái</span><span><?= e($statusLabel) ?></span></div>
                                <?php if (!empty($log['error_message'])): ?>
                                    <div class="log-alert danger"><?= e((string) $log['error_message']) ?></div>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if ($logs === []): ?>
                <div class="muted">Chưa có log nào.</div>
            <?php endif; ?>
        </div>
        <div class="panel-body" style="padding-top: 0;">
            <?php $perPageOptions = [20, 50, 100, 200]; ?>
            <?php require base_path('views/partials/pagination.php'); ?>
        </div>
    </section>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const logPreviewRecords = window.TeleSenderApp?.readJsonScript('[data-log-preview-records]', {}) || {};
    const customEmojiLibrary = <?= json_encode(array_map(static fn ($emoji) => [
        'id' => $emoji['id'],
        'name' => $emoji['name'],
        'slug' => $emoji['slug'],
        'fallback_emoji' => $emoji['fallback_emoji'],
        'preview_url' => url('/custom-emojis/preview?id=' . (int) $emoji['id']),
    ], $customEmojis), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const emojiMap = new Map(customEmojiLibrary.map((emoji) => [String(emoji.slug).toLowerCase(), emoji]));

    document.querySelectorAll('[data-log-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const details = toggle.parentElement?.querySelector('[data-log-details]');
            if (!(details instanceof HTMLElement)) return;
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            details.hidden = expanded;
        });
    });

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function emojiVisualMarkup(emoji) {
        const fallback = escapeHtml(String(emoji?.fallback_emoji || ''));
        const previewUrl = escapeHtml(String(emoji?.preview_url || ''));
        const image = previewUrl !== ''
            ? `<img class="custom-emoji-image" src="${previewUrl}" alt="" loading="lazy" decoding="async" data-custom-emoji-image>`
            : '';

        return `<span class="custom-emoji-preview template-inline-emoji"><span class="custom-emoji-fallback">${fallback}</span>${image}</span>`;
    }

    function bindCustomEmojiPreviews(scope) {
        scope.querySelectorAll('[data-custom-emoji-image]').forEach((image) => {
            if (image.dataset.previewBound === '1') {
                return;
            }

            image.dataset.previewBound = '1';
            const container = image.closest('.custom-emoji-preview');
            const showImage = () => container?.classList.add('is-loaded');
            const removeImage = () => image.remove();

            image.addEventListener('load', showImage, { once: true });
            image.addEventListener('error', removeImage, { once: true });

            if (image.complete) {
                image.naturalWidth > 0 ? showImage() : removeImage();
            }
        });
    }

    function bindSpoilerPreviews(scope) {
        scope.querySelectorAll('tg-spoiler').forEach((spoiler) => {
            if (spoiler.dataset.spoilerBound === '1') {
                return;
            }

            spoiler.dataset.spoilerBound = '1';
            spoiler.setAttribute('role', 'button');
            spoiler.setAttribute('tabindex', '0');
            spoiler.setAttribute('aria-label', 'Hiện hoặc ẩn nội dung spoiler');

            const toggle = () => spoiler.classList.toggle('is-revealed');
            spoiler.addEventListener('click', toggle);
            spoiler.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    toggle();
                }
            });
        });
    }

    function renderSafeHtml(value) {
        const tokenized = String(value || '').replace(/\{\{ce:([a-z0-9._-]+)\}\}/ig, (token, slug) => (
            `<span data-log-emoji="${String(slug).toLowerCase()}"></span>`
        ));
        const source = document.createElement('template');
        const output = document.createElement('div');
        const allowedTags = new Set(['B', 'STRONG', 'I', 'EM', 'U', 'INS', 'S', 'STRIKE', 'DEL', 'CODE', 'PRE', 'BLOCKQUOTE', 'TG-SPOILER', 'A', 'BR']);
        source.innerHTML = tokenized;

        function cleanNode(node) {
            if (node.nodeType === Node.TEXT_NODE) {
                return document.createTextNode(node.textContent || '');
            }

            if (!(node instanceof HTMLElement)) {
                return document.createDocumentFragment();
            }

            const emojiSlug = node.getAttribute('data-log-emoji');

            if (node.tagName === 'SPAN' && emojiSlug) {
                const emoji = emojiMap.get(emojiSlug);
                const holder = document.createElement('template');

                if (emoji) {
                    holder.innerHTML = emojiVisualMarkup(emoji);
                    return holder.content.firstElementChild || document.createTextNode('');
                }

                return document.createTextNode(`{{ce:${emojiSlug}}}`);
            }

            if (!allowedTags.has(node.tagName)) {
                const fragment = document.createDocumentFragment();
                node.childNodes.forEach((child) => fragment.appendChild(cleanNode(child)));
                return fragment;
            }

            const clean = document.createElement(node.tagName.toLowerCase());

            if (node.tagName === 'A') {
                const href = (node.getAttribute('href') || '').trim();
                if (/^(https?:|tg:)/i.test(href)) {
                    clean.setAttribute('href', href);
                    clean.setAttribute('target', '_blank');
                    clean.setAttribute('rel', 'noreferrer');
                }
            }

            node.childNodes.forEach((child) => clean.appendChild(cleanNode(child)));
            return clean;
        }

        source.content.childNodes.forEach((node) => output.appendChild(cleanNode(node)));
        return output.innerHTML
            .replace(/\n/g, '<br>')
            .replace(/<br>(<(?:blockquote|pre|table)\b)/gi, '$1')
            .replace(/(<\/(?:blockquote|pre|table)>)<br>/gi, '$1');
    }

    document.querySelectorAll('[data-log-message-preview]').forEach((preview) => {
        const logId = preview.getAttribute('data-log-message-preview') || '';
        const record = logPreviewRecords[String(logId)];

        if (!record) {
            return;
        }

        preview.innerHTML = String(record.parse_mode || '').toUpperCase() === 'HTML'
            ? renderSafeHtml(record.body || '')
            : escapeHtml(record.body || '').replace(/\n/g, '<br>');
        bindCustomEmojiPreviews(preview);
        bindSpoilerPreviews(preview);
    });
});
</script>
