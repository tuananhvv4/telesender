<?php

declare(strict_types=1);

$templateRecords = [];
$savedMessageContentKinds = [
    'photo' => ['label' => 'Có ảnh', 'icon' => 'fa-regular fa-image'],
    'video' => ['label' => 'Có video', 'icon' => 'fa-solid fa-video'],
    'animation' => ['label' => 'Có ảnh động', 'icon' => 'fa-regular fa-file-video'],
    'document' => ['label' => 'Có tài liệu', 'icon' => 'fa-regular fa-file'],
    'audio' => ['label' => 'Có âm thanh', 'icon' => 'fa-solid fa-music'],
    'voice' => ['label' => 'Có tin nhắn thoại', 'icon' => 'fa-solid fa-microphone'],
    'video_note' => ['label' => 'Có video tròn', 'icon' => 'fa-solid fa-circle-play'],
    'sticker' => ['label' => 'Có sticker', 'icon' => 'fa-regular fa-note-sticky'],
];

foreach ($templates as $template) {
    $templateRecords[(int) $template['id']] = [
        'id' => (int) $template['id'],
        'name' => (string) $template['name'],
        'label_id' => isset($template['label_id']) && $template['label_id'] !== null ? (int) $template['label_id'] : null,
        'body' => (string) $template['body'],
        'parse_mode' => (string) ($template['parse_mode'] ?? 'HTML'),
        'is_active' => (int) ($template['is_active'] ?? 1),
        'mode' => (string) ($template['mode'] ?? 'text'),
        'saved_snapshot' => ($template['saved_snapshot'] ?? null) ? [
            'message_text' => (string) ($template['saved_snapshot']['message_text'] ?? ''),
            'media_type' => (string) ($template['saved_snapshot']['media_type'] ?? ''),
            'media_file_name' => (string) ($template['saved_snapshot']['media_file_name'] ?? ''),
            'media_mime_type' => (string) ($template['saved_snapshot']['media_mime_type'] ?? ''),
            'media_size' => $template['saved_snapshot']['media_size'] !== null ? (int) $template['saved_snapshot']['media_size'] : null,
            'telegram_created_at' => (string) ($template['saved_snapshot']['telegram_created_at'] ?? ''),
            'telegram_message_id' => (int) ($template['saved_snapshot']['telegram_message_id'] ?? 0),
        ] : null,
    ];
}
?>
<section class="stack page-shell page-templates">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Nội dung chiến dịch</div>
            <h1>Mẫu tin nhắn</h1>
            <p>Soạn, phân loại và tái sử dụng nội dung gửi Telegram từ một thư viện thống nhất.</p>
        </div>
        <div class="tc-page-actions">
            <button class="button primary" type="button" id="open_template_create">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                Tạo mẫu mới
            </button>
            <button class="button secondary" type="button" id="open_forward_create">
                <i class="fa-solid fa-share" aria-hidden="true"></i>
                Từ Saved Messages
            </button>
        </div>
    </header>

    <section class="panel template-library-panel listing-panel tc-list-panel" data-live-region="templates-panel">
        <script type="application/json" data-template-records><?= json_encode($templateRecords, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
        <div class="panel-header">
            <div>
                <div class="tc-section-eyebrow">Thư viện nội dung</div>
                <h2 class="panel-title">Danh sách mẫu tin nhắn</h2>
                <p class="panel-copy">Tìm nhanh theo tên, nhãn hoặc nội dung mẫu.</p>
            </div>
            <form class="toolbar-form" method="get" action="<?= e(url('/templates')) ?>">
                <?php if ((int) request()->query('per_page', 0) > 0): ?>
                    <input type="hidden" name="per_page" value="<?= e((string) request()->query('per_page')) ?>">
                <?php endif; ?>
                <div class="toolbar-search">
                    <input class="input" type="text" name="q" value="<?= e($searchQuery ?? '') ?>" placeholder="Tìm theo tên mẫu, nội dung, nhãn, chế độ parse...">
                    <button class="button secondary" type="submit">Lọc</button>
                    <?php if (($searchQuery ?? '') !== ''): ?>
                        <a class="button secondary" href="<?= e(url('/templates')) ?>">Xóa lọc</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <div class="panel-body list listing-body template-listing-grid tc-template-list">
            <div class="tc-template-list-head" aria-hidden="true">
                <span>Tên mẫu</span><span>Chế độ</span><span>Hành động</span>
            </div>
            <?php foreach ($templates as $template): ?>
                <?php
                $isForwardTemplate = ($template['mode'] ?? 'text') === 'forward';
                $sourceMediaType = trim((string) ($template['source_media_type'] ?? ''));
                $contentKind = $sourceMediaType !== ''
                    ? ($savedMessageContentKinds[$sourceMediaType] ?? ['label' => 'Có media', 'icon' => 'fa-regular fa-file-image'])
                    : ['label' => 'Chỉ văn bản', 'icon' => 'fa-solid fa-align-left'];
                $totalSchedules = (int) ($template['schedules_count'] ?? 0);
                $activeSchedules = (int) ($template['active_schedules_count'] ?? 0);
                $inactiveSchedules = (int) ($template['inactive_schedules_count'] ?? 0);
                ?>
                <article class="list-item template-library-item entity-list-item tc-template-row">
                    <div class="template-library-head">
                        <span class="tc-record-icon"><i class="fa-regular fa-file-lines" aria-hidden="true"></i></span>
                        <div class="tc-record-main">
                            <strong><?= e($template['name']) ?></strong>
                            <div class="small muted tc-template-meta">
                                <span class="tc-template-sched-breakdown">
                                    <span><?= e((string) $totalSchedules) ?> lịch gửi</span>
                                    <span aria-hidden="true">·</span>
                                    <span class="tc-template-sched-stat is-active<?= $activeSchedules === 0 ? ' is-zero' : '' ?>"><?= e((string) $activeSchedules) ?> hoạt động</span>
                                    <span aria-hidden="true">·</span>
                                    <span class="tc-template-sched-stat is-inactive<?= $inactiveSchedules === 0 ? ' is-zero' : '' ?>"><?= e((string) $inactiveSchedules) ?> không hoạt động</span>
                                    <?php if (!empty($template['label_name'])): ?>
                                        <span aria-hidden="true">·</span>
                                        <span><?= e($template['label_name']) ?></span>
                                    <?php endif; ?>
                                </span>
                                <?php if ($isForwardTemplate): ?>
                                    <span class="tc-template-content-kind <?= $sourceMediaType !== '' ? 'has-media' : 'text-only' ?>" title="<?= e($contentKind['label']) ?>">
                                        <i class="<?= e($contentKind['icon']) ?>" aria-hidden="true"></i>
                                        <?= e($contentKind['label']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="tc-template-mode">
                        <span class="badge <?= $isForwardTemplate ? 'info' : '' ?>"><?= $isForwardTemplate ? 'Saved Messages' : e($template['parse_mode']) ?></span>
                        <span class="badge <?= (int) $template['is_active'] === 1 ? 'success' : 'warning' ?>"><?= (int) $template['is_active'] === 1 ? 'Đang bật' : 'Tạm tắt' ?></span>
                    </div>
                    <div class="template-library-preview" <?= $isForwardTemplate ? '' : 'data-template-listing-preview="' . e((string) $template['id']) . '"' ?>>
                        <?= nl2br(e(mb_substr(strip_tags($templatePreviewBodies[(int) $template['id']] ?? $template['body']), 0, 240))) ?>
                    </div>
                    <div class="inline-actions tc-template-actions">
                        <a class="tc-icon-button" href="<?= e(url('/schedules?message_template_id=' . (int) $template['id'])) ?>" title="Xem lịch gửi" aria-label="Xem lịch gửi"><i class="fa-regular fa-paper-plane" aria-hidden="true"></i></a>
                        <?php if ($isForwardTemplate): ?>
                            <?php if (!empty($template['saved_snapshot'])): ?><button class="tc-icon-button" type="button" data-forward-template-view="<?= e((string) $template['id']) ?>" title="Xem nội dung đã lưu" aria-label="Xem nội dung đã lưu"><i class="fa-regular fa-eye" aria-hidden="true"></i></button><?php endif; ?>
                            <button class="tc-icon-button" type="button" data-forward-template-edit="<?= e((string) $template['id']) ?>" title="Đổi tên mẫu" aria-label="Đổi tên mẫu"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                        <?php else: ?>
                            <button class="tc-icon-button" type="button" data-template-edit="<?= e((string) $template['id']) ?>" title="Sửa mẫu" aria-label="Sửa mẫu"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                        <?php endif; ?>
                        <button class="tc-icon-button" type="button" data-template-clone="<?= e((string) $template['id']) ?>" title="Nhân bản mẫu" aria-label="Nhân bản mẫu"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
                        <form method="post" action="<?= e(url('/templates/delete')) ?>" data-ajax-form data-ajax-refresh="templates-panel">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $template['id']) ?>">
                            <button class="tc-icon-button danger" type="submit" title="Xóa mẫu" aria-label="Xóa mẫu"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if ($templates === []): ?>
                <div class="muted">Chưa có mẫu tin nhắn nào.</div>
            <?php endif; ?>
            <?php $perPageOptions = [10, 15, 20, 30, 50]; ?>
            <?php require base_path('views/partials/pagination.php'); ?>
        </div>
    </section>
</section>

<template id="template_editor_template">
    <div class="grid grid-2 template-workspace template-editor-workspace">
        <section class="card template-editor-card">
            <form class="form-grid" method="post" action="<?= e(url('/templates')) ?>" data-template-form>
                <?= csrf_field() ?>
                <div class="form-feedback" data-form-feedback hidden></div>

                <div class="template-form-meta">
                    <div class="field template-name-field">
                        <label for="template_modal_name">Tên mẫu tin nhắn</label>
                        <input class="input" id="template_modal_name" type="text" name="name" value="" placeholder="Ví dụ: Bảng giá dịch vụ" required data-template-name>
                    </div>
                    <div class="field template-label-field">
                        <label for="template_modal_label_id">Nhãn</label>
                        <select class="select" id="template_modal_label_id" name="label_id" data-template-label>
                            <option value="">Không gắn nhãn</option>
                            <?php foreach ($labels as $label): ?>
                                <option value="<?= e((string) $label['id']) ?>"><?= e($label['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field template-parse-field">
                        <label for="template_modal_parse_mode">Chế độ parse</label>
                        <select class="select" id="template_modal_parse_mode" name="parse_mode" data-template-parse-mode>
                            <?php foreach (['HTML' => 'HTML · trình soạn thảo', 'Markdown' => 'Markdown · mã nguồn', 'TEXT' => 'TEXT · văn bản thuần'] as $mode => $modeLabel): ?>
                                <option value="<?= e($mode) ?>" <?= $mode === 'HTML' ? 'selected' : '' ?>><?= e($modeLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="template-rich-hint">
                        <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                        <span><strong>Telegram Rich Text</strong> hỗ trợ định dạng và bảng native. Tài khoản gửi bảng cần Telegram Premium.</span>
                    </div>
                </div>

                <div class="field template-editor-field">
                    <div class="template-editor-label-row">
                        <label for="template_modal_body">Nội dung tin nhắn</label>
                        <span class="template-editor-mode-badge"><i class="fa-brands fa-telegram" aria-hidden="true"></i> Rich Text</span>
                    </div>
                    <div class="template-rich-editor" data-template-rich-editor>
                        <div class="template-editor-toolbar" role="toolbar" aria-label="Định dạng nội dung">
                            <div class="template-editor-tool-group" role="group" aria-label="Lịch sử">
                                <button class="template-editor-tool" type="button" data-editor-action="undo" aria-label="Hoàn tác" title="Hoàn tác"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-action="redo" aria-label="Làm lại" title="Làm lại"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i></button>
                            </div>
                            <div class="template-editor-tool-group" role="group" aria-label="Định dạng chữ">
                                <button class="template-editor-tool" type="button" data-editor-command="bold" aria-label="In đậm" title="In đậm"><strong>B</strong></button>
                                <button class="template-editor-tool" type="button" data-editor-command="italic" aria-label="In nghiêng" title="In nghiêng"><em>I</em></button>
                                <button class="template-editor-tool" type="button" data-editor-command="underline" aria-label="Gạch chân" title="Gạch chân"><u>U</u></button>
                                <button class="template-editor-tool" type="button" data-editor-command="strikeThrough" aria-label="Gạch ngang" title="Gạch ngang"><s>S</s></button>
                                <button class="template-editor-tool" type="button" data-editor-command="inlineCode" aria-label="Mã nội tuyến" title="Mã nội tuyến"><i class="fa-solid fa-code" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-command="spoiler" aria-label="Nội dung ẩn" title="Nội dung ẩn (spoiler)"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i></button>
                            </div>
                            <div class="template-editor-tool-group" role="group" aria-label="Khối nội dung">
                                <button class="template-editor-tool" type="button" data-editor-block="blockquote" aria-label="Trích dẫn" title="Trích dẫn"><i class="fa-solid fa-quote-left" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-block="pre" aria-label="Khối mã" title="Khối mã"><i class="fa-solid fa-file-code" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-action="link" aria-label="Chèn liên kết" title="Chèn liên kết"><i class="fa-solid fa-link" aria-hidden="true"></i></button>
                            </div>
                            <div class="template-editor-tool-group" role="group" aria-label="Danh sách">
                                <button class="template-editor-tool" type="button" data-editor-action="unorderedList" aria-label="Danh sách dấu chấm" title="Danh sách dấu chấm"><i class="fa-solid fa-list-ul" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-action="orderedList" aria-label="Danh sách đánh số" title="Danh sách đánh số"><i class="fa-solid fa-list-ol" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-action="indent" aria-label="Tăng thụt lề" title="Tăng thụt lề"><i class="fa-solid fa-indent" aria-hidden="true"></i></button>
                                <button class="template-editor-tool" type="button" data-editor-action="outdent" aria-label="Giảm thụt lề" title="Giảm thụt lề"><i class="fa-solid fa-outdent" aria-hidden="true"></i></button>
                            </div>
                            <div class="template-editor-tool-group template-editor-table-tools" role="group" aria-label="Bảng">
                                <button class="template-editor-tool template-editor-tool-wide" type="button" data-editor-action="insertTable" aria-label="Chèn bảng" title="Chèn bảng 3 × 3"><i class="fa-solid fa-table" aria-hidden="true"></i><span>Bảng</span></button>
                                <button class="template-editor-tool template-editor-tool-glyph" type="button" data-editor-action="addRowAfter" data-editor-table-only aria-label="Thêm hàng" title="Thêm hàng bên dưới">H+</button>
                                <button class="template-editor-tool template-editor-tool-glyph" type="button" data-editor-action="deleteRow" data-editor-table-only aria-label="Xóa hàng" title="Xóa hàng hiện tại">H−</button>
                                <button class="template-editor-tool template-editor-tool-glyph" type="button" data-editor-action="addColumnAfter" data-editor-table-only aria-label="Thêm cột" title="Thêm cột bên phải">C+</button>
                                <button class="template-editor-tool template-editor-tool-glyph" type="button" data-editor-action="deleteColumn" data-editor-table-only aria-label="Xóa cột" title="Xóa cột hiện tại">C−</button>
                                <button class="template-editor-tool" type="button" data-editor-action="toggleHeaderRow" data-editor-table-only aria-label="Đổi hàng tiêu đề" title="Đổi hàng tiêu đề"><i class="fa-solid fa-heading" aria-hidden="true"></i></button>
                                <button class="template-editor-tool template-editor-tool-danger" type="button" data-editor-action="deleteTable" data-editor-table-only aria-label="Xóa bảng" title="Xóa bảng"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                            </div>
                            <div class="template-editor-tool-group" role="group" aria-label="Công cụ khác">
                                <button class="template-editor-tool" type="button" data-editor-command="removeFormat" aria-label="Xóa định dạng" title="Xóa định dạng"><i class="fa-solid fa-eraser" aria-hidden="true"></i></button>
                                <button
                                    class="template-editor-tool template-editor-tool-wide template-editor-emoji-toggle"
                                    type="button"
                                    aria-label="Chọn Premium Emoji"
                                    aria-expanded="false"
                                    data-editor-emoji-toggle
                                >
                                    <i class="fa-regular fa-face-smile" aria-hidden="true"></i>
                                    <span>Emoji</span>
                                </button>
                            </div>
                        </div>
                        <div
                            class="template-editor-surface"
                            id="template_modal_body"
                            data-placeholder="Nhập nội dung tin nhắn..."
                            data-template-editor-surface
                        ></div>

                        <div class="template-emoji-popover" hidden data-template-emoji-popover>
                            <div class="template-emoji-popover-head">
                                <div>
                                    <strong>Premium Emoji</strong>
                                </div>
                                <div class="inline-actions">
                                    <a class="template-emoji-manage-link" href="<?= e(url('/custom-emojis')) ?>">Quản lý</a>
                                    <button class="template-emoji-popover-close" type="button" aria-label="Đóng bộ chọn emoji" data-editor-emoji-close>
                                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <?php if ($customEmojis !== []): ?>
                                <input class="input template-emoji-search" type="text" placeholder="Tìm theo tên hoặc từ khóa..." aria-label="Tìm Premium Emoji" data-emoji-picker-search>
                                <div class="chip-row template-emoji-filters">
                                    <button class="chip active" type="button" data-emoji-filter="all">Tất cả</button>
                                    <button class="chip" type="button" data-emoji-filter="recent">Gần đây</button>
                                </div>
                                <div class="template-emoji-grid" data-template-emoji-grid></div>
                            <?php else: ?>
                                <div class="template-emoji-empty muted small">Chưa có emoji tùy chỉnh trong thư viện.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <textarea name="body" hidden data-template-body></textarea>

                    <div class="field" hidden data-template-used-tokens-field>
                        <label>Emoji đang dùng</label>
                        <div class="chip-row" data-template-used-tokens></div>
                    </div>
                </div>
                <label class="checkbox-row template-active-row">
                    <input type="checkbox" name="is_active" value="1" checked data-template-active>
                    <span class="template-active-switch" aria-hidden="true"></span>
                    <span class="template-active-copy">
                        <strong>Kích hoạt mẫu tin nhắn</strong>
                        <small>Mẫu có thể được chọn khi gửi nhanh hoặc lên lịch.</small>
                    </span>
                </label>
                <div class="actions">
                    <button class="button secondary" type="button" data-crud-modal-close>Hủy</button>
                    <button class="button primary" type="submit" data-template-submit data-loading-text="Đang lưu..."><i class="fa-regular fa-floppy-disk" aria-hidden="true"></i> Lưu mẫu</button>
                </div>
            </form>
        </section>

        <aside class="template-preview-rail">
            <section class="card template-preview-card">
                <div class="template-preview-head">
                    <div>
                        <h2 class="section-title">Bản xem trước</h2>
                        <p class="section-copy">Nội dung và Premium Emoji sẽ hiển thị gần giống khi gửi trên Telegram.</p>
                    </div>
                </div>

                <div class="template-preview-issues" hidden data-template-preview-issues-item>
                    <div class="stack" data-template-preview-issues></div>
                </div>

                <div class="template-preview-surface" data-template-preview-surface>Nhập nội dung để xem trước tin nhắn.</div>
            </section>
        </aside>
    </div>
</template>

<template id="forward_template_rename">
    <form class="form-grid" method="post" action="<?= e(url('/templates/update')) ?>" data-forward-rename-form>
        <?= csrf_field() ?>
        <input type="hidden" name="id" data-forward-rename-id>
        <input type="hidden" name="label_id" data-forward-rename-label>
        <input type="hidden" name="is_active" value="1" data-forward-rename-active>
        <div class="form-feedback" data-form-feedback hidden></div>
        <div class="field">
            <label for="forward_template_rename_name">Tên mẫu</label>
            <input class="input" id="forward_template_rename_name" name="name" required maxlength="190" data-forward-rename-name>
        </div>
        <div class="tc-forward-source-lock">
            <i class="fa-solid fa-lock" aria-hidden="true"></i>
            <div>
                <strong>Nội dung được giữ nguyên từ Saved Messages</strong>
                <span>Thao tác này chỉ đổi tên hiển thị, không sửa caption hoặc media nguồn trên Telegram.</span>
            </div>
        </div>
        <div class="actions">
            <button class="button primary" type="submit" data-loading-text="Đang cập nhật...">Cập nhật tên</button>
            <button class="button secondary" type="button" data-crud-modal-close>Hủy</button>
        </div>
    </form>
</template>

<template id="forward_template_editor">
    <form class="form-grid" method="post" action="<?= e(url('/templates/forward')) ?>" data-forward-template-form>
        <?= csrf_field() ?>
        <div class="form-feedback" data-form-feedback hidden></div>
        <div class="field">
            <label for="forward_template_account">Telegram account nguồn</label>
            <select class="select" id="forward_template_account" name="source_account_id" required data-forward-account><option value="">Chọn account</option><?php foreach ($telegramAccounts as $account): ?><option value="<?= e((string) $account['id']) ?>" <?= ($account['session_status'] ?? '') !== 'active' ? 'disabled' : '' ?>><?= e((string) $account['name']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="quick-saved-head tc-forward-selection-head"><span class="small muted">Chọn tin nhắn trước, sau đó mới đặt tên mẫu nếu cần.</span><button class="button secondary sm" type="button" data-forward-load><i class="fa-solid fa-rotate"></i> Tải tin nhắn</button></div>
        <input type="hidden" name="source_message_id" data-forward-message-id>
        <div class="quick-saved-grid" data-forward-list><div class="muted">Chọn account rồi tải tin nhắn đã lưu.</div></div>
        <section class="tc-forward-selection" data-forward-selected hidden>
            <div class="tc-forward-selection-head"><div><strong>Nội dung đã chọn</strong><span class="small muted">Bản xem trước sẽ được lưu để bạn xem lại sau này.</span></div></div>
            <div class="tc-forward-preview" data-forward-preview></div>
            <div class="grid grid-2 tc-forward-meta" data-forward-meta></div>
            <div class="field" data-forward-name-wrap hidden>
                <label for="forward_template_name">Tên mẫu (không bắt buộc)</label>
                <input class="input" id="forward_template_name" name="name" maxlength="190" placeholder="Để trống để hệ thống tự đặt tên" data-forward-name>
            </div>
            <label class="checkbox-row"><input type="checkbox" name="is_active" value="1" checked><span>Cho phép sử dụng mẫu forward này</span></label>
        </section>
        <div class="actions"><button class="button primary" type="submit" data-loading-text="Đang lưu..." disabled data-forward-submit>Lưu mẫu forward</button><button class="button secondary" type="button" data-crud-modal-close>Hủy</button></div>
    </form>
</template>

<template id="forward_template_viewer">
    <div class="tc-forward-viewer">
        <div class="tc-forward-viewer-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Đây là bản lưu nội dung để xem lại. Khi gửi, hệ thống vẫn chuyển tiếp tin nhắn gốc từ Telegram.</span></div>
        <div class="tc-forward-viewer-content" data-forward-viewer-content></div>
        <div class="tc-forward-viewer-meta" data-forward-viewer-meta></div>
        <div class="actions"><button class="button secondary" type="button" data-crud-modal-close>Đóng</button></div>
    </div>
</template>

<script src="<?= e(asset('saved-template.js')) ?>" defer></script>
<script src="<?= e(asset('telegram-template-editor.js')) ?>" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
(function () {
    const customEmojiLibrary = <?= json_encode(array_map(static fn ($emoji) => [
        'id' => $emoji['id'],
        'name' => $emoji['name'],
        'slug' => $emoji['slug'],
        'emoji_identifier' => $emoji['emoji_identifier'],
        'fallback_emoji' => $emoji['fallback_emoji'],
        'keywords' => $emoji['keywords'] ?? '',
        'notes' => $emoji['notes'] ?? '',
        'library_scope' => $emoji['library_scope'] ?? 'owned',
        'scope_label' => $emoji['scope_label'] ?? 'Riêng',
        'source_user_name' => $emoji['source_user_name'] ?? '',
        'preview_url' => url('/custom-emojis/preview?id=' . (int) $emoji['id']),
        'token' => '{{ce:' . $emoji['slug'] . '}}',
    ], $customEmojis), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const customEmojiMap = new Map(customEmojiLibrary.map((emoji) => [String(emoji.slug).toLowerCase(), emoji]));
    const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const previewUrl = <?= json_encode(url('/templates/preview'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const createUrl = <?= json_encode(url('/templates'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const updateUrl = <?= json_encode(url('/templates/update'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const cloneUrl = <?= json_encode(url('/templates/clone'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const createButton = document.getElementById('open_template_create');
    const editorTemplate = document.getElementById('template_editor_template');
    const forwardRenameTemplate = document.getElementById('forward_template_rename');
    const forwardViewerTemplate = document.getElementById('forward_template_viewer');
    let templateRecords = window.TeleSenderApp?.readJsonScript('[data-template-records]', {}) || {};

    if (!editorTemplate || !window.TeleSenderCrudModal || !window.TeleSenderApp) {
        return;
    }

    const recentStorageKey = 'tele_sender_custom_emoji_recent';

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function readStoredList(key) {
        try {
            const parsed = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(parsed) ? parsed.filter((item) => typeof item === 'string') : [];
        } catch (error) {
            return [];
        }
    }

    function writeStoredList(key, values) {
        localStorage.setItem(key, JSON.stringify(values.slice(0, 24)));
    }

    function emojiVisualMarkup(emoji, extraClass = '') {
        const fallback = escapeHtml(String(emoji?.fallback_emoji || ''));
        const previewUrl = escapeHtml(String(emoji?.preview_url || ''));
        const className = ['custom-emoji-preview', extraClass].filter(Boolean).join(' ');
        const image = previewUrl !== ''
            ? `<img class="custom-emoji-image" src="${previewUrl}" alt="" loading="lazy" decoding="async" data-custom-emoji-image>`
            : '';

        return `<span class="${className}"><span class="custom-emoji-fallback">${fallback}</span>${image}</span>`;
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
                if (image.naturalWidth > 0) {
                    showImage();
                } else {
                    removeImage();
                }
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

    function renderSafeTelegramPreview(value, emojiMap) {
        const tokenized = String(value || '').replace(/\{\{ce:([a-z0-9._-]+)\}\}/ig, (token, slug) => (
            `<span data-preview-emoji="${String(slug).toLowerCase()}"></span>`
        ));
        const source = document.createElement('template');
        const output = document.createElement('div');
        const allowedTags = new Set([
            'B', 'STRONG', 'I', 'EM', 'U', 'INS', 'S', 'STRIKE', 'DEL', 'CODE', 'PRE',
            'BLOCKQUOTE', 'TG-SPOILER', 'A', 'BR', 'TABLE', 'TBODY', 'THEAD', 'TFOOT',
            'TR', 'TH', 'TD',
        ]);
        source.innerHTML = tokenized;

        function cleanNode(node) {
            if (node.nodeType === Node.TEXT_NODE) {
                return document.createTextNode(node.textContent || '');
            }

            if (!(node instanceof HTMLElement)) {
                return document.createDocumentFragment();
            }

            const emojiSlug = node.getAttribute('data-preview-emoji');

            if (node.tagName === 'SPAN' && emojiSlug) {
                const emoji = emojiMap.get(emojiSlug);
                const holder = document.createElement('template');

                if (emoji) {
                    holder.innerHTML = emojiVisualMarkup(emoji, 'template-inline-emoji');
                    return holder.content.firstElementChild || document.createTextNode('');
                }

                const missing = document.createElement('span');
                missing.className = 'template-token-missing';
                missing.textContent = `Token thiếu: {{ce:${emojiSlug}}}`;
                return missing;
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

            if (node.tagName === 'TABLE') {
                clean.setAttribute('data-rich-table', 'true');
            }

            if (['TH', 'TD'].includes(node.tagName)) {
                ['colspan', 'rowspan'].forEach((attribute) => {
                    const size = Number.parseInt(node.getAttribute(attribute) || '', 10);
                    if (Number.isInteger(size) && size > 1) clean.setAttribute(attribute, String(size));
                });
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

    function renderTemplateContent(value, emojiMap, parseMode = 'HTML') {
        if (String(parseMode || '').toUpperCase() === 'HTML') {
            return renderSafeTelegramPreview(value, emojiMap);
        }

        return escapeHtml(String(value || ''))
            .replace(/\{\{ce:([a-z0-9._-]+)\}\}/ig, (token, slug) => {
                const emoji = emojiMap.get(String(slug).toLowerCase());

                if (!emoji) {
                    return `<span class="template-token-missing">${escapeHtml(token)}</span>`;
                }

                return emojiVisualMarkup(emoji, 'template-inline-emoji');
            })
            .replace(/\n/g, '<br>');
    }

    function renderTemplateListingPreviews() {
        document.querySelectorAll('[data-template-listing-preview]').forEach((preview) => {
            const templateId = preview.getAttribute('data-template-listing-preview') || '';
            const record = templateRecords[String(templateId)];

            if (!record) {
                return;
            }

            preview.innerHTML = renderTemplateContent(record.body || '', customEmojiMap, record.parse_mode || 'HTML');
            bindCustomEmojiPreviews(preview);
            bindSpoilerPreviews(preview);
        });
    }

    function getRecents() {
        return readStoredList(recentStorageKey);
    }

    function openTemplateModal(mode, templateId = null) {
        const fragment = editorTemplate.content.cloneNode(true);
        const wrapper = document.createElement('div');
        wrapper.appendChild(fragment);

        const form = wrapper.querySelector('[data-template-form]');
        const nameInput = wrapper.querySelector('[data-template-name]');
        const bodyInput = wrapper.querySelector('[data-template-body]');
        const richEditor = wrapper.querySelector('[data-template-rich-editor]');
        const editorSurface = wrapper.querySelector('[data-template-editor-surface]');
        const parseModeInput = wrapper.querySelector('[data-template-parse-mode]');
        const labelInput = wrapper.querySelector('[data-template-label]');
        const activeInput = wrapper.querySelector('[data-template-active]');
        const submitButton = wrapper.querySelector('[data-template-submit]');
        const emojiPickerToggle = wrapper.querySelector('[data-editor-emoji-toggle]');
        const emojiPickerPopover = wrapper.querySelector('[data-template-emoji-popover]');
        const emojiPickerClose = wrapper.querySelector('[data-editor-emoji-close]');
        const emojiPickerSearch = wrapper.querySelector('[data-emoji-picker-search]');
        const emojiGrid = wrapper.querySelector('[data-template-emoji-grid]');
        const usedTokensWrap = wrapper.querySelector('[data-template-used-tokens]');
        const usedTokensField = wrapper.querySelector('[data-template-used-tokens-field]');
        const previewIssuesWrap = wrapper.querySelector('[data-template-preview-issues]');
        const previewIssuesItem = wrapper.querySelector('[data-template-preview-issues-item]');
        const previewSurface = wrapper.querySelector('[data-template-preview-surface]');
        const emojiFilterButtons = wrapper.querySelectorAll('[data-emoji-filter]');
        let templatePreviewTimer = null;
        let telegramEditor = null;
        let activeEmojiFilter = 'all';
        const emojiPickerMobileQuery = window.matchMedia('(max-width: 760px)');
        const emojiMap = customEmojiMap;

        if (
            !form || !nameInput || !bodyInput || !richEditor || !editorSurface || !emojiPickerToggle || !emojiPickerPopover
            || !parseModeInput || !labelInput || !activeInput || !submitButton
            || !usedTokensWrap || !usedTokensField || !previewIssuesWrap || !previewIssuesItem || !previewSurface
        ) {
            return;
        }

        if (mode === 'edit') {
            const record = templateRecords[String(templateId)] || null;

            if (!record) {
                window.TeleSenderApp.showFlash('error', 'Không tìm thấy template để chỉnh sửa.');
                return;
            }

            form.action = updateUrl;
            nameInput.value = record.name || '';
            bodyInput.value = record.body || '';
            parseModeInput.value = record.parse_mode || 'HTML';
            labelInput.value = record.label_id !== null && record.label_id !== undefined ? String(record.label_id) : '';
            activeInput.checked = Number(record.is_active || 0) === 1;
            submitButton.textContent = 'Cập nhật mẫu';

            const idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'id';
            idField.value = String(record.id || '');
            form.prepend(idField);
        } else {
            form.action = createUrl;
            nameInput.value = '';
            bodyInput.value = '';
            parseModeInput.value = 'HTML';
            labelInput.value = '';
            activeInput.checked = true;
            submitButton.textContent = 'Tạo mẫu';
        }

        if (!window.TeleSenderTelegramEditor) {
            window.TeleSenderApp.showFlash('error', 'Không thể tải trình soạn thảo. Hãy tải lại trang và thử lại.');
            return;
        }

        let currentParseMode = parseModeInput.value || 'HTML';
        telegramEditor = window.TeleSenderTelegramEditor.create({
            element: editorSurface,
            root: wrapper,
            content: bodyInput.value,
            emojis: customEmojiLibrary,
            getParseMode: () => parseModeInput.value || 'HTML',
            forceHtml: () => {
                parseModeInput.value = 'HTML';
                currentParseMode = 'HTML';
            },
            onUpdate: (value) => {
                bodyInput.value = value;
                scheduleTemplatePreview();
            },
        });

        setEditorContent(bodyInput.value);

        function pushRecent(slug) {
            const recents = getRecents().filter((item) => item !== slug);
            recents.unshift(slug);
            writeStoredList(recentStorageKey, recents);
        }

        function setEmojiPickerOpen(open) {
            emojiPickerPopover.hidden = !open;
            emojiPickerToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            emojiPickerToggle.classList.toggle('active', open);
            richEditor.classList.toggle('emoji-picker-open', open);

            if (open) {
                positionEmojiPicker();
                renderEmojiGrid();
                requestAnimationFrame(() => emojiPickerSearch?.focus());
            } else {
                if (emojiPickerPopover.parentElement !== richEditor) {
                    richEditor.appendChild(emojiPickerPopover);
                }
            }
        }

        function positionEmojiPicker() {
            if (emojiPickerPopover.hidden) {
                return;
            }

            const parent = emojiPickerMobileQuery.matches ? document.body : richEditor;
            if (emojiPickerPopover.parentElement !== parent) {
                parent.appendChild(emojiPickerPopover);
            }
        }

        function syncEmojiTileState() {
            emojiFilterButtons.forEach((button) => {
                button.classList.toggle('active', button.getAttribute('data-emoji-filter') === activeEmojiFilter);
            });
        }

        function filteredEmojiLibrary() {
            const search = (emojiPickerSearch?.value || '').trim().toLowerCase();
            const recents = getRecents();

            return customEmojiLibrary.filter((emoji) => {
                const haystack = [emoji.name, emoji.slug, emoji.keywords, emoji.notes, emoji.scope_label, emoji.source_user_name].join(' ').toLowerCase();
                const matchesSearch = search === '' || haystack.includes(search);

                if (!matchesSearch) {
                    return false;
                }

                if (activeEmojiFilter === 'recent') {
                    return recents.includes(String(emoji.slug));
                }

                return true;
            }).sort((left, right) => {
                const recentsOrder = getRecents();
                const leftRecentIndex = recentsOrder.indexOf(String(left.slug));
                const rightRecentIndex = recentsOrder.indexOf(String(right.slug));

                if (activeEmojiFilter === 'recent') {
                    return (leftRecentIndex === -1 ? 999 : leftRecentIndex) - (rightRecentIndex === -1 ? 999 : rightRecentIndex);
                }

                return String(left.name).localeCompare(String(right.name));
            });
        }

        function setEditorContent(value) {
            telegramEditor?.setContent(value, parseModeInput.value);
            telegramEditor?.setMode(parseModeInput.value);
            bodyInput.value = telegramEditor?.getValue(parseModeInput.value) || '';
        }

        function syncBodyFromEditor() {
            bodyInput.value = telegramEditor?.getValue(parseModeInput.value) || '';
            return bodyInput.value;
        }

        function insertEmojiAtCursor(emoji) {
            parseModeInput.value = 'HTML';
            currentParseMode = 'HTML';
            telegramEditor?.setMode('HTML');
            telegramEditor?.insertEmoji(emoji);
            syncBodyFromEditor();
        }

        function bindEmojiGridEvents() {
            emojiGrid?.querySelectorAll('.template-emoji-tile').forEach((button) => {
                button.addEventListener('click', () => {
                    const slug = button.getAttribute('data-emoji-slug');
                    const emoji = emojiMap.get(String(slug || '').toLowerCase());

                    if (!emoji) return;

                    insertEmojiAtCursor(emoji);
                    if (slug) pushRecent(slug);
                    syncEmojiTileState();
                    renderEmojiGrid();
                    setEmojiPickerOpen(false);
                    scheduleTemplatePreview();
                });
            });
        }

        function renderEmojiGrid() {
            if (!emojiGrid) {
                return;
            }

            const items = filteredEmojiLibrary();

            if (items.length === 0) {
                emojiGrid.innerHTML = '<div class="template-emoji-empty muted small" style="grid-column: 1 / -1;">Không có custom emoji nào khớp với bộ lọc hiện tại.</div>';
                return;
            }

            emojiGrid.innerHTML = items.map((emoji) => `
                <button
                    class="template-emoji-tile"
                    type="button"
                    data-emoji-slug="${escapeHtml(String(emoji.slug))}"
                    title="${escapeHtml(String(emoji.name))}"
                    aria-label="${escapeHtml(String(emoji.name))}"
                >
                    ${emojiVisualMarkup(emoji, 'template-emoji-symbol')}
                </button>
            `).join('');

            bindEmojiGridEvents();
            bindCustomEmojiPreviews(emojiGrid);
        }

        async function renderTemplatePreview() {
            syncBodyFromEditor();
            const formData = new URLSearchParams();
            formData.set('_token', csrfToken);
            formData.set('body', bodyInput.value);
            formData.set('parse_mode', parseModeInput.value || 'HTML');

            try {
                const payload = await window.TeleSenderApp.fetchJson(previewUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    },
                    body: formData.toString(),
                });

                previewSurface.innerHTML = renderTemplateContent(
                    bodyInput.value,
                    emojiMap,
                    parseModeInput.value || 'HTML'
                );
                const issues = Array.isArray(payload.issues) ? payload.issues : [];
                if (payload.requires_rich_message) {
                    issues.push('Bảng sẽ được gửi bằng Telegram Rich Text native; account gửi cần Telegram Premium.');
                }
                previewIssuesItem.hidden = issues.length === 0;
                previewIssuesWrap.innerHTML = issues.length > 0
                    ? issues.map((issue) => `<div class="badge warning">${escapeHtml(issue)}</div>`).join('')
                    : '';

                const used = Array.isArray(payload.used_emojis) ? payload.used_emojis : [];
                usedTokensField.hidden = used.length === 0;
                usedTokensWrap.innerHTML = used.length > 0
                    ? used.map((emoji) => {
                        const libraryEmoji = emojiMap.get(String(emoji.slug || '').toLowerCase()) || emoji;
                        return `<span class="chip template-used-emoji-chip">${emojiVisualMarkup(libraryEmoji, 'template-used-emoji')} <span>${escapeHtml(String(emoji.name || ''))}</span></span>`;
                    }).join('')
                    : '';

                bindCustomEmojiPreviews(wrapper);
                bindSpoilerPreviews(previewSurface);
            } catch (error) {
                previewIssuesItem.hidden = false;
                previewIssuesWrap.innerHTML = `<div class="badge danger">${escapeHtml(error.message || 'Preview thất bại.')}</div>`;
            }
        }

        function scheduleTemplatePreview() {
            if (templatePreviewTimer !== null) {
                clearTimeout(templatePreviewTimer);
            }

            templatePreviewTimer = setTimeout(() => {
                renderTemplatePreview();
            }, 180);
        }

        emojiPickerToggle.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            telegramEditor?.focus();
        });
        emojiPickerToggle.addEventListener('click', () => {
            setEmojiPickerOpen(emojiPickerPopover.hidden);
        });
        emojiPickerClose?.addEventListener('click', () => setEmojiPickerOpen(false));

        function handleEmojiPickerOutsideClick(event) {
            const target = event.target;

            if (
                emojiPickerPopover.hidden
                || !(target instanceof Node)
                || emojiPickerPopover.contains(target)
                || emojiPickerToggle.contains(target)
            ) {
                return;
            }

            setEmojiPickerOpen(false);
        }

        function handleEmojiPickerEscape(event) {
            if (event.key === 'Escape' && !emojiPickerPopover.hidden) {
                setEmojiPickerOpen(false);
                telegramEditor?.focus();
            }
        }

        document.addEventListener('pointerdown', handleEmojiPickerOutsideClick);
        document.addEventListener('keydown', handleEmojiPickerEscape);
        emojiPickerMobileQuery.addEventListener('change', positionEmojiPicker);

        parseModeInput.addEventListener('change', () => {
            const nextMode = parseModeInput.value || 'HTML';

            if (
                currentParseMode === 'HTML'
                && nextMode !== 'HTML'
                && telegramEditor?.hasRichContent()
                && !window.confirm('Chuyển khỏi HTML sẽ loại bỏ định dạng, danh sách và Premium Emoji trong nội dung. Bạn có muốn tiếp tục?')
            ) {
                parseModeInput.value = currentParseMode;
                telegramEditor.setMode(currentParseMode);
                return;
            }

            bodyInput.value = telegramEditor?.getValue(nextMode) || '';
            currentParseMode = nextMode;
            telegramEditor?.setContent(bodyInput.value, currentParseMode);
            telegramEditor?.setMode(currentParseMode);
            bodyInput.value = telegramEditor?.getValue(currentParseMode) || '';
            scheduleTemplatePreview();
        });
        emojiPickerSearch?.addEventListener('input', renderEmojiGrid);

        emojiFilterButtons.forEach((button) => {
            button.addEventListener('click', () => {
                activeEmojiFilter = button.getAttribute('data-emoji-filter') || 'all';
                syncEmojiTileState();
                renderEmojiGrid();
            });
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            syncBodyFromEditor();

            await window.TeleSenderApp.submitAjaxForm(form, {
                closeCrudModalOnSuccess: true,
                refreshRegionsOnSuccess: ['[data-live-region="templates-panel"]'],
            });
        });

        syncEmojiTileState();
        renderEmojiGrid();
        renderTemplatePreview();

        window.TeleSenderCrudModal.open({
            title: mode === 'edit' ? 'Cập nhật mẫu tin nhắn' : 'Tạo mẫu tin nhắn mới',
            description: 'Soạn nội dung, định dạng theo Telegram và chèn Premium Emoji.',
            size: 'xl',
            content: wrapper,
            onClose() {
                if (templatePreviewTimer !== null) {
                    clearTimeout(templatePreviewTimer);
                }
                document.removeEventListener('pointerdown', handleEmojiPickerOutsideClick);
                document.removeEventListener('keydown', handleEmojiPickerEscape);
                emojiPickerMobileQuery.removeEventListener('change', positionEmojiPicker);
                telegramEditor?.destroy();
                emojiPickerPopover.remove();
            },
        });
    }

    function openForwardRenameModal(templateId) {
        const record = templateRecords[String(templateId)] || null;

        if (!record || record.mode !== 'forward' || !forwardRenameTemplate) {
            window.TeleSenderApp.showFlash('error', 'Không tìm thấy mẫu Saved Messages để chỉnh sửa.');
            return;
        }

        const fragment = forwardRenameTemplate.content.cloneNode(true);
        const form = fragment.querySelector('[data-forward-rename-form]');
        const idInput = fragment.querySelector('[data-forward-rename-id]');
        const nameInput = fragment.querySelector('[data-forward-rename-name]');
        const labelInput = fragment.querySelector('[data-forward-rename-label]');
        const activeInput = fragment.querySelector('[data-forward-rename-active]');

        if (!form || !idInput || !nameInput || !labelInput || !activeInput) {
            return;
        }

        idInput.value = String(record.id || '');
        nameInput.value = record.name || '';
        labelInput.value = record.label_id !== null && record.label_id !== undefined ? String(record.label_id) : '';
        activeInput.disabled = Number(record.is_active || 0) !== 1;

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            try {
                await window.TeleSenderApp.submitAjaxForm(form, {
                    closeCrudModalOnSuccess: true,
                    refreshRegionsOnSuccess: ['[data-live-region="templates-panel"]'],
                });
            } catch (_) {}
        });

        window.TeleSenderCrudModal.open({
            title: 'Đổi tên mẫu Saved Messages',
            description: 'Đặt tên dễ nhận biết hơn cho mẫu forward này.',
            size: 'sm',
            content: fragment,
        });

        window.setTimeout(() => {
            nameInput.focus();
            nameInput.select();
        }, 20);
    }

    function openForwardViewModal(templateId) {
        const record = templateRecords[String(templateId)] || null;
        const snapshot = record?.saved_snapshot || null;
        if (!record || record.mode !== 'forward' || !snapshot || !forwardViewerTemplate) {
            window.TeleSenderApp.showFlash('error', 'Không tìm thấy nội dung đã lưu.');
            return;
        }

        const fragment = forwardViewerTemplate.content.cloneNode(true);
        const content = fragment.querySelector('[data-forward-viewer-content]');
        const meta = fragment.querySelector('[data-forward-viewer-meta]');
        const mediaLabels = {
            photo: 'Ảnh', video: 'Video', animation: 'Ảnh động', document: 'Tài liệu',
            audio: 'Âm thanh', voice: 'Tin nhắn thoại', video_note: 'Video tròn', sticker: 'Sticker',
        };
        const bytes = Number(snapshot.media_size);
        const size = Number.isFinite(bytes) && bytes > 0
            ? `${bytes >= 1024 * 1024 ? (bytes / (1024 * 1024)).toFixed(1) + ' MB' : (bytes / 1024).toFixed(0) + ' KB'}`
            : '';
        const createdAt = snapshot.telegram_created_at
            ? new Date(String(snapshot.telegram_created_at).replace(' ', 'T') + 'Z')
            : null;
        const createdAtLabel = createdAt && !Number.isNaN(createdAt.getTime())
            ? new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(createdAt)
            : (snapshot.telegram_created_at || '');
        const details = [
            ['Loại nội dung', mediaLabels[snapshot.media_type] || (snapshot.message_text ? 'Văn bản' : 'Nội dung')],
            ['Thời gian', createdAtLabel],
            ['Tên tệp', snapshot.media_file_name],
            ['Dung lượng', size],
            ['Mã tin nhắn Telegram', snapshot.telegram_message_id ? String(snapshot.telegram_message_id) : ''],
        ].filter((item) => item[1]);
        content.innerHTML = snapshot.message_text
            ? `<p>${escapeHtml(snapshot.message_text).replaceAll('\n', '<br>')}</p>`
            : `<p class="muted">[${escapeHtml(mediaLabels[snapshot.media_type] || 'Nội dung không có văn bản')}]</p>`;
        meta.innerHTML = details.map(([label, value]) => `<div><span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong></div>`).join('');
        window.TeleSenderCrudModal.open({
            title: `Nội dung đã lưu · ${record.name}`,
            description: 'Bản xem trước được lưu tại thời điểm tạo mẫu.',
            size: 'md',
            content: fragment,
        });
    }

    async function handleCloneTemplate(templateId, triggerButton) {
        const record = templateRecords[String(templateId)] || null;

        if (!record) {
            window.TeleSenderApp.showFlash('error', 'Không tìm thấy mẫu tin nhắn để nhân bản.');
            return;
        }

        const confirmed = await window.TeleSenderApp.requestModal('confirm', {
            title: 'Nhân bản mẫu tin nhắn',
            message: `Bạn có muốn nhân bản mẫu "${record.name || ''}" không?\nSau khi nhân bản, màn hình chỉnh sửa mẫu mới sẽ tự mở để bạn kiểm tra nhanh.`,
            confirmText: 'Nhân bản',
            cancelText: 'Hủy',
            confirmClass: 'primary',
        });

        if (!confirmed) {
            return;
        }

        if (triggerButton) {
            triggerButton.disabled = true;
        }

        try {
            const formData = new FormData();
            formData.append('_token', csrfToken);
            formData.append('id', String(record.id || templateId));

            const payload = await window.TeleSenderApp.fetchJson(cloneUrl, {
                method: 'POST',
                body: formData,
            });

            window.TeleSenderApp.showFlash('success', payload.message || 'Đã nhân bản mẫu tin nhắn.');
            await window.TeleSenderApp.refreshRegions(['[data-live-region="templates-panel"]']);

            const cloned = payload.template || null;
            if (cloned && cloned.id) {
                templateRecords[String(cloned.id)] = cloned;
                if (cloned.mode === 'forward') {
                    openForwardRenameModal(cloned.id);
                } else {
                    openTemplateModal('edit', cloned.id);
                }
            }
        } catch (error) {
            window.TeleSenderApp.showFlash('error', error?.message || 'Không thể nhân bản mẫu tin nhắn.');
        } finally {
            if (triggerButton) {
                triggerButton.disabled = false;
            }
        }
    }

    createButton?.addEventListener('click', () => {
        openTemplateModal('create');
    });

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const cloneButton = target?.closest('[data-template-clone]');

        if (cloneButton) {
            handleCloneTemplate(cloneButton.getAttribute('data-template-clone'), cloneButton);
            return;
        }

        const forwardViewButton = target?.closest('[data-forward-template-view]');

        if (forwardViewButton) {
            openForwardViewModal(forwardViewButton.getAttribute('data-forward-template-view'));
            return;
        }

        const forwardButton = target?.closest('[data-forward-template-edit]');

        if (forwardButton) {
            openForwardRenameModal(forwardButton.getAttribute('data-forward-template-edit'));
            return;
        }

        const button = target?.closest('[data-template-edit]');

        if (!button) {
            return;
        }

        openTemplateModal('edit', button.getAttribute('data-template-edit'));
    });

    document.addEventListener('app:regions:refreshed', () => {
        templateRecords = window.TeleSenderApp.readJsonScript('[data-template-records]', {});
        renderTemplateListingPreviews();
    });

    renderTemplateListingPreviews();
})();
});
</script>
