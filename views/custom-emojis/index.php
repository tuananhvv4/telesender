<?php

declare(strict_types=1);

$sharedEmojiSource = $sharedEmojiSource ?? [];
$sharedCustomEmojis = $sharedCustomEmojis ?? [];
$telegramAccounts = is_array($telegramAccounts ?? null) ? $telegramAccounts : [];
$searchQuery = (string) ($searchQuery ?? '');
$importRowsState = is_array($importRowsState ?? null) ? array_values($importRowsState) : [];
$importShouldOpen = (bool) ($importShouldOpen ?? false);
$isSuperAdmin = user_is_super_admin();
$emojiRecords = [];

foreach ($customEmojis as $emoji) {
    $emojiRecords[(int) $emoji['id']] = [
        'id' => (int) $emoji['id'],
        'name' => (string) $emoji['name'],
        'slug' => (string) $emoji['slug'],
        'emoji_identifier' => (string) $emoji['emoji_identifier'],
        'fallback_emoji' => (string) $emoji['fallback_emoji'],
        'keywords' => (string) ($emoji['keywords'] ?? ''),
        'notes' => (string) ($emoji['notes'] ?? ''),
        'is_active' => (int) ($emoji['is_active'] ?? 1),
    ];
}
?>
<section class="stack page-shell page-emojis">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy"><div class="tc-eyebrow"><span></span>Thư viện biểu cảm</div><h1>Telegram Premium Emoji</h1><p>Quản lý emoji dùng trong mẫu tin; chỉ áp dụng cho tài khoản Telegram Premium.</p></div>
        <div class="tc-page-actions">
            <button class="button primary" type="button" id="open_custom_emoji_create">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                Thêm emoji
            </button>
            <button class="button secondary" type="button" data-emoji-tg-import-open>
                <i class="fa-brands fa-telegram" aria-hidden="true"></i>
                Import từ Telegram
            </button>
            <button class="button secondary" type="button" data-emoji-import-open>
                <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
                Import nhanh
            </button>
        </div>
    </header>

    <div data-live-region="custom-emojis-shell">
    <script type="application/json" data-emoji-records><?= json_encode($emojiRecords, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
    <div class="emoji-shared-strip">
        <?php if ($isSuperAdmin): ?>
            <span class="badge info">Đang chia sẻ <?= e((string) ($sharedEmojiSource['source_count'] ?? 0)) ?> emoji</span>
            <span class="small muted">Admin con dùng ở chế độ chỉ đọc; emoji riêng trùng slug sẽ được ưu tiên.</span>
        <?php else: ?>
            <?php if (!empty($sharedEmojiSource['source_available'])): ?>
                <span class="badge info">Dùng chung: <?= e((string) ($sharedEmojiSource['source_count'] ?? 0)) ?> emoji</span>
                <span class="small muted">Từ <?= e((string) ($sharedEmojiSource['source_user_name'] ?? 'Super admin')) ?> · Emoji riêng trùng slug sẽ được ưu tiên.</span>
            <?php else: ?>
                <span class="small muted">Chưa có thư viện emoji dùng chung từ super admin.</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <section class="panel listing-panel tc-list-panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Thư viện riêng của tôi</h2>
            </div>
            <form class="toolbar-form" method="get" action="<?= e(url('/custom-emojis')) ?>">
                <?php if ((int) request()->query('per_page', 0) > 0): ?>
                    <input type="hidden" name="per_page" value="<?= e((string) request()->query('per_page')) ?>">
                <?php endif; ?>
                <div class="toolbar-search">
                    <input class="input" type="search" name="q" value="<?= e($searchQuery) ?>" placeholder="Tìm theo tên, slug, ID...">
                    <button class="button secondary" type="submit">Lọc</button>
                    <?php if ($searchQuery !== ''): ?>
                        <a class="button secondary" href="<?= e(url('/custom-emojis')) ?>">Xóa lọc</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <div class="panel-body emoji-library-grid listing-body">
            <?php foreach ($customEmojis as $emoji): ?>
                <?php
                $noteSummary = trim((string) ($emoji['notes'] ?? ''));
                $isActive = (int) ($emoji['is_active'] ?? 1) === 1;
                ?>
                <article class="emoji-library-card" <?= $noteSummary !== '' ? 'title="' . e($noteSummary) . '"' : '' ?>>
                    <div class="emoji-library-main">
                        <span class="emoji-library-symbol custom-emoji-preview">
                            <span class="custom-emoji-fallback"><?= e($emoji['fallback_emoji']) ?></span>
                            <img
                                class="custom-emoji-image"
                                src="<?= e(url('/custom-emojis/preview?id=' . (int) $emoji['id'])) ?>"
                                alt=""
                                loading="lazy"
                                decoding="async"
                                onload="this.parentElement.classList.add('is-loaded')"
                                onerror="this.remove()"
                            >
                        </span>
                        <div class="emoji-library-info">
                            <div class="emoji-library-name-row">
                                <span class="emoji-status-dot <?= $isActive ? 'is-active' : 'is-off' ?>" title="<?= $isActive ? 'Đang bật' : 'Tạm tắt' ?>"></span>
                                <strong title="<?= e($emoji['name']) ?>"><?= e($emoji['name']) ?></strong>
                            </div>
                            <span class="small muted">Dùng: <?= e((string) ($emoji['usage_count'] ?? 0)) ?></span>
                        </div>
                    </div>

                    <div class="inline-actions emoji-library-actions">
                        <button class="tc-icon-button" type="button" data-emoji-edit="<?= e((string) $emoji['id']) ?>" title="Sửa emoji" aria-label="Sửa emoji"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                        <form method="post" action="<?= e(url('/custom-emojis/delete')) ?>" data-ajax-form data-ajax-refresh="custom-emojis-shell">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $emoji['id']) ?>">
                            <button class="tc-icon-button danger" type="submit" title="Xóa emoji" aria-label="Xóa emoji"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($customEmojis === []): ?>
                <div class="muted">Chưa có custom emoji riêng nào. Bạn có thể bấm Import từ Telegram hoặc Import nhanh.</div>
            <?php endif; ?>
            <?php $perPageOptions = [18, 30, 48, 72]; ?>
            <?php require base_path('views/partials/pagination.php'); ?>
        </div>
    </section>

    <?php if (!$isSuperAdmin): ?>
        <section class="panel listing-panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Thư viện dùng chung</h2>
                </div>
                <?php if (!empty($sharedEmojiSource['source_available'])): ?>
                    <span class="badge info"><?= e((string) ($sharedEmojiSource['source_count'] ?? 0)) ?> emoji</span>
                <?php endif; ?>
            </div>
            <div class="panel-body emoji-library-grid listing-body">
                <?php foreach ($sharedCustomEmojis as $emoji): ?>
                    <?php
                    $noteSummary = trim((string) ($emoji['notes'] ?? ''));
                    $isOverridden = (int) ($emoji['is_overridden'] ?? 0) === 1;
                    ?>
                    <article class="emoji-library-card" <?= $noteSummary !== '' ? 'title="' . e($noteSummary) . '"' : '' ?>>
                        <div class="emoji-library-main">
                            <span class="emoji-library-symbol custom-emoji-preview">
                                <span class="custom-emoji-fallback"><?= e($emoji['fallback_emoji']) ?></span>
                                <img
                                    class="custom-emoji-image"
                                    src="<?= e(url('/custom-emojis/preview?id=' . (int) $emoji['id'])) ?>"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    onload="this.parentElement.classList.add('is-loaded')"
                                    onerror="this.remove()"
                                >
                            </span>
                            <div class="emoji-library-info">
                                <div class="emoji-library-name-row">
                                    <strong title="<?= e($emoji['name']) ?>"><?= e($emoji['name']) ?></strong>
                                </div>
                                <span class="small muted">
                                    <?= $isOverridden ? 'Đã ghi đè bằng emoji riêng' : 'Chỉ đọc · ' . e((string) ($emoji['source_user_name'] ?? 'Super admin')) ?>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>

                <?php if ($sharedCustomEmojis === []): ?>
                    <div class="muted">
                        <?= !empty($sharedEmojiSource['source_available'])
                            ? 'Super admin chưa có emoji dùng chung nào đang bật.'
                            : 'Hiện chưa có thư viện dùng chung từ super admin.' ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
</section>

<template id="custom_emoji_form_template">
    <form class="form-grid emoji-compact-form" method="post" action="<?= e(url('/custom-emojis')) ?>">
        <?= csrf_field() ?>
        <div class="form-feedback" data-form-feedback hidden></div>

        <div class="emoji-form-core">
            <div class="field emoji-form-name-field">
                <label for="emoji_modal_name">Tên gợi nhớ</label>
                <input class="input" id="emoji_modal_name" type="text" name="name" placeholder="Ví dụ: Fire Cat" required data-emoji-field="name">
            </div>

            <div class="field emoji-form-id-field">
                <label for="emoji_modal_identifier">Emoji ID</label>
                <input class="input mono" id="emoji_modal_identifier" type="text" name="emoji_identifier" placeholder="Lấy ID từ @emojiid_get_bot" required data-emoji-field="emoji_identifier">
            </div>

            <div class="field">
                <label for="emoji_modal_fallback">Icon dự phòng</label>
                <input class="input emoji-fallback-input" id="emoji_modal_fallback" type="text" name="fallback_emoji" placeholder="🔥" required data-emoji-field="fallback_emoji">
            </div>
        </div>

        <label class="checkbox-row">
            <input type="checkbox" name="is_active" value="1" checked data-emoji-field="is_active">
            <span>Kích hoạt emoji này để dùng trong bộ chọn</span>
        </label>

        <details class="emoji-form-advanced">
            <summary>
                <span>Thông tin nâng cao</span>
                <small>Slug, từ khóa và ghi chú</small>
            </summary>
            <div class="emoji-form-advanced-body">
                <div class="emoji-form-advanced-grid">
                    <div class="field">
                        <label for="emoji_modal_slug">Slug nội bộ</label>
                        <input class="input mono" id="emoji_modal_slug" type="text" name="slug" placeholder="Ví dụ: fire-cat" required data-emoji-field="slug" data-touched="0">
                    </div>

                    <div class="field">
                        <label for="emoji_modal_keywords">Từ khóa tìm kiếm</label>
                        <input class="input" id="emoji_modal_keywords" type="text" name="keywords" placeholder="fire, cat, promo" data-emoji-field="keywords">
                    </div>
                </div>

                <div class="field">
                    <label for="emoji_modal_notes">Ghi chú</label>
                    <textarea class="textarea" id="emoji_modal_notes" name="notes" rows="2" placeholder="Mô tả ngắn để dễ nhận biết." data-emoji-field="notes"></textarea>
                </div>
            </div>
        </details>

        <div class="actions">
            <button class="button primary" type="submit" data-loading-text="Đang lưu...">Lưu emoji</button>
            <button class="button secondary" type="button" data-crud-modal-close>Hủy</button>
        </div>
    </form>
</template>

<div class="app-modal emoji-import-modal" id="emoji_import_modal" hidden aria-hidden="true">
    <div class="app-modal-backdrop" data-emoji-import-close></div>
    <div class="app-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="emoji_import_title">
        <div class="app-modal-head">
            <div>
                <h2 class="app-modal-title" id="emoji_import_title">Import nhanh custom emoji</h2>
                <div class="small muted">Slug được tự tạo theo tên.</div>
            </div>
            <button class="app-modal-dismiss" type="button" data-emoji-import-close aria-label="Đóng popup">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <form method="post" action="<?= e(url('/custom-emojis/import-bulk')) ?>" id="emoji_import_form">
            <?= csrf_field() ?>
            <div class="app-modal-body emoji-import-body">
                <div class="form-feedback" data-form-feedback hidden></div>

                <div class="emoji-bulk-paste-box">
                    <textarea class="textarea" id="emoji_bulk_paste_input" rows="2" placeholder="Dán nhanh nhiều dòng: Tên | Emoji ID | Icon (hoặc dán mã &lt;tg-emoji emoji-id=&quot;...&quot;&gt;🔥&lt;/tg-emoji&gt;)"></textarea>
                    <button class="button secondary sm" id="emoji_bulk_paste_parse" type="button">Phân tích vào bảng</button>
                </div>

                <div class="table-wrap emoji-import-table-wrap">
                    <table class="emoji-import-table">
                        <colgroup>
                            <col class="emoji-import-col-index">
                            <col>
                            <col class="emoji-import-col-id">
                            <col class="emoji-import-col-fallback">
                            <col class="emoji-import-col-check">
                            <col class="emoji-import-col-action">
                        </colgroup>
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>Tên gợi nhớ</th>
                            <th>Emoji ID</th>
                            <th>Icon dự phòng</th>
                            <th>Bật</th>
                            <th>Xóa</th>
                        </tr>
                        </thead>
                        <tbody id="emoji_import_rows"></tbody>
                    </table>
                </div>

                <div class="emoji-import-toolbar">
                    <button class="button secondary" id="emoji_import_add_row" type="button">Thêm dòng</button>
                </div>
            </div>

            <div class="app-modal-actions">
                <button class="button secondary" type="button" data-emoji-import-close>Đóng</button>
                <button class="button primary" type="submit" data-loading-text="Đang import...">Import vào hệ thống</button>
            </div>
        </form>
    </div>
</div>

<div class="app-modal emoji-import-modal" id="emoji_tg_import_modal" hidden aria-hidden="true">
    <div class="app-modal-backdrop" data-emoji-tg-import-close></div>
    <div class="app-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="emoji_tg_import_title">
        <div class="app-modal-head">
            <div>
                <h2 class="app-modal-title" id="emoji_tg_import_title">Import tự động từ Telegram</h2>
                <div class="small muted">Lấy trực tiếp toàn bộ bộ emoji (pack) hoặc quét từ Saved Messages.</div>
            </div>
            <button class="app-modal-dismiss" type="button" data-emoji-tg-import-close aria-label="Đóng popup">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <div class="app-modal-body emoji-tg-import-body">
            <div class="form-feedback" id="emoji_tg_import_feedback" hidden></div>

            <?php if ($telegramAccounts === []): ?>
                <div class="log-alert warning">Bạn cần kết nối ít nhất 1 tài khoản Telegram đang hoạt động trước khi lấy emoji từ Telegram.</div>
            <?php else: ?>
                <div class="emoji-tg-import-account-row">
                    <div class="field" style="flex:1 1 240px;">
                        <label for="emoji_tg_account_id">Tài khoản Telegram dùng để đọc</label>
                        <select class="select" id="emoji_tg_account_id">
                            <?php foreach ($telegramAccounts as $tgAccount): ?>
                                <option value="<?= e((string) $tgAccount['id']) ?>"><?= e($tgAccount['name']) ?><?= !empty($tgAccount['tg_username']) ? ' (@' . e($tgAccount['tg_username']) . ')' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="emoji-tg-tabs" role="tablist">
                        <button class="button primary sm" type="button" data-tg-tab="pack" aria-selected="true">Bộ Emoji (Pack / Link)</button>
                        <button class="button secondary sm" type="button" data-tg-tab="saved" aria-selected="false">Quét Saved Messages</button>
                    </div>
                </div>

                <div data-tg-panel="pack" class="emoji-tg-panel">
                    <div class="emoji-tg-pack-controls">
                        <input class="input" type="text" id="emoji_tg_pack_input" placeholder="Dán link https://t.me/addemoji/TenBo hoặc nhập short_name...">
                        <button class="button primary sm" type="button" id="emoji_tg_load_pack_btn">Tải bộ</button>
                        <button class="button secondary sm" type="button" id="emoji_tg_load_installed_btn">Bộ đã cài trên nick</button>
                    </div>
                    <div class="emoji-tg-pack-list" id="emoji_tg_installed_packs" hidden></div>
                </div>

                <div data-tg-panel="saved" class="emoji-tg-panel" hidden>
                    <div class="emoji-tg-saved-bar">
                        <span class="small muted">Mẹo: Gửi các custom emoji muốn lấy vào <strong>Saved Messages</strong> trên Telegram rồi bấm Quét.</span>
                        <button class="button primary sm" type="button" id="emoji_tg_scan_saved_btn">Quét 50 tin gần nhất</button>
                    </div>
                </div>

                <div class="emoji-tg-results" id="emoji_tg_results" hidden>
                    <div class="emoji-tg-results-toolbar">
                        <div class="inline-actions">
                            <button class="button secondary sm" type="button" id="emoji_tg_select_new">Chọn tất cả mới</button>
                            <button class="button secondary sm" type="button" id="emoji_tg_deselect_all">Bỏ chọn</button>
                        </div>
                        <span class="small muted" id="emoji_tg_selected_count">Đã chọn: 0</span>
                    </div>
                    <div class="emoji-tg-items-grid" id="emoji_tg_items_grid"></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="app-modal-actions">
            <button class="button secondary" type="button" data-emoji-tg-import-close>Đóng</button>
            <?php if ($telegramAccounts !== []): ?>
                <button class="button primary" type="button" id="emoji_tg_submit_btn" disabled>Import 0 emoji</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
(function () {
    const createButton = document.getElementById('open_custom_emoji_create');
    const formTemplate = document.getElementById('custom_emoji_form_template');
    const importModal = document.getElementById('emoji_import_modal');
    const importForm = document.getElementById('emoji_import_form');
    const importRowsBody = document.getElementById('emoji_import_rows');
    const importAddRowButton = document.getElementById('emoji_import_add_row');
    const createUrl = <?= json_encode(url('/custom-emojis'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const updateUrl = <?= json_encode(url('/custom-emojis/update'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const tgPacksUrl = <?= json_encode(url('/custom-emojis/telegram/packs'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const tgPackItemsUrl = <?= json_encode(url('/custom-emojis/telegram/pack-items'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const tgSavedScanUrl = <?= json_encode(url('/custom-emojis/telegram/saved-scan'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const tgPreviewUrl = <?= json_encode(url('/custom-emojis/telegram/preview'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const tgImportUrl = <?= json_encode(url('/custom-emojis/import-telegram'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const initialImportRows = <?= json_encode($importRowsState, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const importShouldOpen = <?= $importShouldOpen ? 'true' : 'false' ?>;
    let emojiRecords = window.TeleSenderApp?.readJsonScript('[data-emoji-records]', {}) || {};
    let importRowCounter = 0;

    function slugifyEmojiName(value) {
        return String(value)
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9._-]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function wireEmojiSlugAuto(form) {
        const nameInput = form.querySelector('[data-emoji-field="name"]');
        const slugInput = form.querySelector('[data-emoji-field="slug"]');

        if (!nameInput || !slugInput) {
            return;
        }

        nameInput.addEventListener('input', () => {
            if (slugInput.dataset.touched === '1') {
                return;
            }

            slugInput.value = slugifyEmojiName(nameInput.value);
        });

        slugInput.addEventListener('input', () => {
            slugInput.dataset.touched = slugInput.value.trim() === '' ? '0' : '1';
        });
    }

    function openEmojiModal(mode, emojiId = null) {
        if (!formTemplate || !window.TeleSenderCrudModal || !window.TeleSenderApp) {
            return;
        }

        const fragment = formTemplate.content.cloneNode(true);
        const wrapper = document.createElement('div');
        wrapper.appendChild(fragment);

        const form = wrapper.querySelector('form');
        const nameInput = wrapper.querySelector('[data-emoji-field="name"]');
        const slugInput = wrapper.querySelector('[data-emoji-field="slug"]');
        const identifierInput = wrapper.querySelector('[data-emoji-field="emoji_identifier"]');
        const fallbackInput = wrapper.querySelector('[data-emoji-field="fallback_emoji"]');
        const keywordsInput = wrapper.querySelector('[data-emoji-field="keywords"]');
        const notesInput = wrapper.querySelector('[data-emoji-field="notes"]');
        const activeInput = wrapper.querySelector('[data-emoji-field="is_active"]');

        if (!form || !nameInput || !slugInput || !identifierInput || !fallbackInput || !keywordsInput || !notesInput || !activeInput) {
            return;
        }

        if (mode === 'edit') {
            const record = emojiRecords[String(emojiId)] || null;

            if (!record) {
                window.TeleSenderApp.showFlash('error', 'Không tìm thấy emoji để chỉnh sửa.');
                return;
            }

            form.action = updateUrl;
            nameInput.value = record.name || '';
            slugInput.value = record.slug || '';
            slugInput.dataset.touched = record.slug ? '1' : '0';
            identifierInput.value = record.emoji_identifier || '';
            fallbackInput.value = record.fallback_emoji || '🔥';
            keywordsInput.value = record.keywords || '';
            notesInput.value = record.notes || '';
            activeInput.checked = Number(record.is_active || 0) === 1;

            const idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'id';
            idField.value = String(record.id || '');
            form.prepend(idField);
        } else {
            form.action = createUrl;
            fallbackInput.value = '🔥';
        }

        wireEmojiSlugAuto(form);

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            await window.TeleSenderApp.submitAjaxForm(form, {
                closeCrudModalOnSuccess: true,
                refreshRegionsOnSuccess: ['[data-live-region="custom-emojis-shell"]'],
            });
        });

        window.TeleSenderCrudModal.open({
            title: mode === 'edit' ? 'Cập nhật emoji riêng' : 'Thêm emoji riêng mới',
            description: mode === 'edit'
                ? 'Cập nhật thông tin hiển thị và trạng thái emoji.'
                : 'Thêm emoji để sử dụng trong bộ chọn của mẫu tin nhắn.',
            size: 'md',
            content: wrapper,
        });
    }

    function normalizeImportRow(row = {}) {
        return {
            name: String(row.name || ''),
            slug: String(row.slug || ''),
            emoji_identifier: String(row.emoji_identifier || ''),
            fallback_emoji: String(row.fallback_emoji || '🔥'),
            keywords: String(row.keywords || ''),
            notes: String(row.notes || ''),
            is_active: row.is_active === 0 || row.is_active === '0' || row.is_active === false ? 0 : 1,
        };
    }

    function buildImportRow(row = {}) {
        const item = normalizeImportRow(row);
        const index = importRowCounter++;

        return `
            <tr data-import-row="${index}">
                <td class="emoji-import-index" data-label="Dòng" data-row-number></td>
                <td data-label="Tên gợi nhớ">
                    <input class="input" type="text" name="rows[${index}][name]" value="${escapeHtml(item.name)}" placeholder="Fire Cat" required data-import-name>
                    <input type="hidden" name="rows[${index}][slug]" value="${escapeHtml(item.slug)}" data-import-slug>
                    <input type="hidden" name="rows[${index}][keywords]" value="${escapeHtml(item.keywords)}">
                    <input type="hidden" name="rows[${index}][notes]" value="${escapeHtml(item.notes)}">
                </td>
                <td data-label="Emoji ID"><input class="input mono" type="text" name="rows[${index}][emoji_identifier]" value="${escapeHtml(item.emoji_identifier)}" placeholder="5318779098686826724" required></td>
                <td data-label="Icon dự phòng"><input class="input emoji-import-fallback" type="text" name="rows[${index}][fallback_emoji]" value="${escapeHtml(item.fallback_emoji)}" placeholder="🔥" required data-import-fallback></td>
                <td class="emoji-import-check-cell" data-label="Bật">
                    <input type="checkbox" name="rows[${index}][is_active]" value="1" ${item.is_active ? 'checked' : ''} data-import-active>
                </td>
                <td class="emoji-import-action-cell" data-label="Xóa">
                    <button class="button danger sm" type="button" data-import-remove-row>Xóa</button>
                </td>
            </tr>
        `;
    }

    function renumberImportRows() {
        if (!importRowsBody) {
            return;
        }

        Array.from(importRowsBody.querySelectorAll('tr')).forEach((row, index) => {
            const numberCell = row.querySelector('[data-row-number]');

            if (numberCell) {
                numberCell.textContent = String(index + 1);
            }
        });
    }

    function addImportRow(row = {}) {
        if (!importRowsBody) {
            return;
        }

        importRowsBody.insertAdjacentHTML('beforeend', buildImportRow(row));
        renumberImportRows();
    }

    function resetImportRow(row) {
        row.querySelectorAll('input:not([type="checkbox"]), textarea').forEach((field) => {
            field.value = '';
        });

        const activeField = row.querySelector('[data-import-active]');
        if (activeField) {
            activeField.checked = true;
        }

        const fallbackField = row.querySelector('[data-import-fallback]');
        if (fallbackField) {
            fallbackField.value = '🔥';
        }
    }

    function ensureImportRows() {
        if (!importRowsBody) {
            return;
        }

        if (!importRowsBody.querySelector('tr')) {
            addImportRow();
            return;
        }

        renumberImportRows();
    }

    function openImportModal() {
        if (!importModal) {
            return;
        }

        ensureImportRows();
        importModal.hidden = false;
        importModal.setAttribute('aria-hidden', 'false');
        window.TeleSenderModalState?.lock();
    }

    function closeImportModal() {
        if (!importModal) {
            return;
        }

        importModal.hidden = true;
        importModal.setAttribute('aria-hidden', 'true');
        window.TeleSenderModalState?.unlock();
    }

    createButton?.addEventListener('click', () => {
        openEmojiModal('create');
    });

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const editButton = target ? target.closest('[data-emoji-edit]') : null;

        if (editButton) {
            openEmojiModal('edit', editButton.getAttribute('data-emoji-edit'));
        }
    });

    document.querySelectorAll('[data-emoji-import-open]').forEach((button) => {
        button.addEventListener('click', openImportModal);
    });

    document.querySelectorAll('[data-emoji-import-close]').forEach((button) => {
        button.addEventListener('click', closeImportModal);
    });

    importAddRowButton?.addEventListener('click', () => {
        addImportRow();
    });

    importRowsBody?.addEventListener('click', (event) => {
        const target = event.target;
        if (!target || typeof target.closest !== 'function') {
            return;
        }

        const removeButton = target.closest('[data-import-remove-row]');
        if (!removeButton) {
            return;
        }

        const row = removeButton.closest('tr');
        if (!row || !importRowsBody) {
            return;
        }

        const rows = importRowsBody.querySelectorAll('tr');

        if (rows.length > 1) {
            row.remove();
        } else {
            resetImportRow(row);
        }

        renumberImportRows();
    });

    importRowsBody?.addEventListener('input', (event) => {
        const target = event.target;
        if (!target || typeof target.matches !== 'function') {
            return;
        }

        if (target.matches('[data-import-name]')) {
            const row = target.closest('tr');
            const slugField = row ? row.querySelector('[data-import-slug]') : null;

            if (slugField) {
                slugField.value = slugifyEmojiName(target.value);
            }
        }
    });

    importForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        await window.TeleSenderApp.submitAjaxForm(importForm, {
            closeOnSuccess() {
                closeImportModal();
            },
            refreshRegionsOnSuccess: ['[data-live-region="custom-emojis-shell"]'],
        });
    });

    document.addEventListener('app:regions:refreshed', () => {
        emojiRecords = window.TeleSenderApp.readJsonScript('[data-emoji-records]', {});
    });

    if (Array.isArray(initialImportRows) && initialImportRows.length > 0) {
        initialImportRows.forEach((row) => addImportRow(row));
    } else {
        ensureImportRows();
    }

    if (importShouldOpen) {
        openImportModal();
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && importModal && !importModal.hidden) {
            closeImportModal();
        }
        if (event.key === 'Escape' && tgImportModal && !tgImportModal.hidden) {
            closeTgImportModal();
        }
    });

    // Quick paste parser inside Import nhanh
    const bulkPasteInput = document.getElementById('emoji_bulk_paste_input');
    const bulkPasteParseBtn = document.getElementById('emoji_bulk_paste_parse');
    bulkPasteParseBtn?.addEventListener('click', () => {
        const raw = String(bulkPasteInput?.value || '').trim();
        if (!raw) return;

        const parsedRows = [];
        const tgRegex = /<tg-emoji\b[^>]*emoji-id=["']([0-9]{5,40})["'][^>]*>([\s\S]*?)<\/tg-emoji>/ig;
        let match;
        while ((match = tgRegex.exec(raw)) !== null) {
            const id = match[1];
            const fallback = (match[2] || '').trim() || '✨';
            parsedRows.push({
                name: `Emoji ${id.slice(-6)}`,
                slug: `emoji-${id.slice(-6)}`,
                emoji_identifier: id,
                fallback_emoji: fallback,
                is_active: 1,
            });
        }

        if (parsedRows.length === 0) {
            raw.split(/\r?\n/).forEach((line) => {
                const clean = line.trim();
                if (!clean) return;
                const parts = clean.split(/\s*\|\s*|\t+|,\s*/).map((p) => p.trim()).filter(Boolean);
                const idPart = parts.find((p) => /^[0-9]{5,40}$/.test(p));
                if (!idPart) return;
                const others = parts.filter((p) => p !== idPart);
                const name = others[0] || `Emoji ${idPart.slice(-6)}`;
                const fallback = others[1] || '✨';
                parsedRows.push({
                    name,
                    slug: slugifyEmojiName(name) || `emoji-${idPart.slice(-6)}`,
                    emoji_identifier: idPart,
                    fallback_emoji: fallback,
                    is_active: 1,
                });
            });
        }

        if (parsedRows.length === 0) {
            window.TeleSenderApp?.showFlash('error', 'Không nhận diện được dòng hợp lệ (cần ID số 5-40 chữ số hoặc thẻ <tg-emoji>).');
            return;
        }

        if (importRowsBody) {
            const existingBlankOnly = importRowsBody.querySelectorAll('tr').length === 1
                && !String(importRowsBody.querySelector('[data-import-name]')?.value || '').trim()
                && !String(importRowsBody.querySelector('input[name*="[emoji_identifier]"]')?.value || '').trim();
            if (existingBlankOnly) {
                importRowsBody.innerHTML = '';
            }
            parsedRows.forEach((row) => addImportRow(row));
            if (bulkPasteInput) bulkPasteInput.value = '';
        }
    });

    // Telegram auto-import modal
    const tgImportModal = document.getElementById('emoji_tg_import_modal');
    const tgFeedback = document.getElementById('emoji_tg_import_feedback');
    const tgAccountSelect = document.getElementById('emoji_tg_account_id');
    const tgPackInput = document.getElementById('emoji_tg_pack_input');
    const tgLoadPackBtn = document.getElementById('emoji_tg_load_pack_btn');
    const tgLoadInstalledBtn = document.getElementById('emoji_tg_load_installed_btn');
    const tgInstalledPacksBox = document.getElementById('emoji_tg_installed_packs');
    const tgScanSavedBtn = document.getElementById('emoji_tg_scan_saved_btn');
    const tgResultsBox = document.getElementById('emoji_tg_results');
    const tgItemsGrid = document.getElementById('emoji_tg_items_grid');
    const tgSelectNewBtn = document.getElementById('emoji_tg_select_new');
    const tgDeselectAllBtn = document.getElementById('emoji_tg_deselect_all');
    const tgSelectedCount = document.getElementById('emoji_tg_selected_count');
    const tgSubmitBtn = document.getElementById('emoji_tg_submit_btn');
    let tgLoadedItems = [];
    let tgPreviewObserver = null;
    let tgPreviewQueue = [];
    let tgPreviewInFlight = 0;
    let tgPreviewGen = 0;

    function resetTgPreviewLoader() {
        tgPreviewGen += 1;
        tgPreviewQueue = [];
        tgPreviewInFlight = 0;
        if (tgPreviewObserver) {
            tgPreviewObserver.disconnect();
            tgPreviewObserver = null;
        }
    }

    function pumpTgPreviewQueue(gen) {
        if (gen !== tgPreviewGen) return;
        while (tgPreviewInFlight < 4 && tgPreviewQueue.length > 0) {
            const img = tgPreviewQueue.shift();
            if (!img || !img.isConnected) continue;
            const src = img.getAttribute('data-tg-preview-src');
            if (!src) continue;
            img.removeAttribute('data-tg-preview-src');
            tgPreviewInFlight += 1;
            const finish = () => {
                if (gen === tgPreviewGen) {
                    tgPreviewInFlight = Math.max(0, tgPreviewInFlight - 1);
                    pumpTgPreviewQueue(gen);
                }
            };
            img.addEventListener('load', () => {
                img.parentElement?.classList.add('is-loaded');
                finish();
            }, { once: true });
            img.addEventListener('error', () => {
                img.remove();
                finish();
            }, { once: true });
            img.src = src;
        }
    }

    function enqueueTgPreview(img, gen) {
        if (gen !== tgPreviewGen || !img || !img.hasAttribute('data-tg-preview-src')) return;
        tgPreviewQueue.push(img);
        pumpTgPreviewQueue(gen);
    }

    function initTgPreviewLoader() {
        if (!tgItemsGrid) return;
        const gen = tgPreviewGen;
        const imgs = tgItemsGrid.querySelectorAll('img[data-tg-preview-src]');
        if (imgs.length === 0) return;

        if ('IntersectionObserver' in window) {
            tgPreviewObserver = new IntersectionObserver((entries) => {
                if (gen !== tgPreviewGen) return;
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    const img = entry.target;
                    tgPreviewObserver?.unobserve(img);
                    enqueueTgPreview(img, gen);
                });
            }, {
                root: tgItemsGrid,
                rootMargin: '140px 0px',
            });
            imgs.forEach((img) => tgPreviewObserver.observe(img));
        } else {
            imgs.forEach((img) => enqueueTgPreview(img, gen));
        }
    }

    function setTgFeedback(type, message) {
        if (!tgFeedback) return;
        if (!message) {
            tgFeedback.hidden = true;
            tgFeedback.textContent = '';
            tgFeedback.className = 'form-feedback';
            return;
        }
        tgFeedback.hidden = false;
        tgFeedback.textContent = message;
        tgFeedback.className = `form-feedback ${type === 'error' ? 'error' : 'success'}`;
    }

    function openTgImportModal() {
        if (!tgImportModal) return;
        setTgFeedback('', '');
        tgImportModal.hidden = false;
        tgImportModal.setAttribute('aria-hidden', 'false');
        window.TeleSenderModalState?.lock();
    }

    function closeTgImportModal() {
        if (!tgImportModal) return;
        resetTgPreviewLoader();
        tgImportModal.hidden = true;
        tgImportModal.setAttribute('aria-hidden', 'true');
        window.TeleSenderModalState?.unlock();
    }

    function updateTgSelectionCount() {
        if (!tgItemsGrid) return;
        const checked = tgItemsGrid.querySelectorAll('[data-tg-item-check]:checked').length;
        if (tgSelectedCount) tgSelectedCount.textContent = `Đã chọn: ${checked}`;
        if (tgSubmitBtn) {
            tgSubmitBtn.disabled = checked === 0;
            tgSubmitBtn.textContent = `Import ${checked} emoji`;
        }
    }

    function renderTgItems(items) {
        resetTgPreviewLoader();
        tgLoadedItems = Array.isArray(items) ? items : [];
        if (!tgResultsBox || !tgItemsGrid) return;

        if (tgLoadedItems.length === 0) {
            tgResultsBox.hidden = true;
            tgItemsGrid.innerHTML = '';
            updateTgSelectionCount();
            return;
        }

        const accountId = tgAccountSelect?.value || '';
        tgResultsBox.hidden = false;
        tgItemsGrid.innerHTML = tgLoadedItems.map((item, idx) => {
            const exists = Boolean(item.already_exists);
            const fallback = escapeHtml(item.fallback_emoji || '✨');
            const name = escapeHtml(item.suggested_name || `Emoji ${idx + 1}`);
            const rawId = String(item.emoji_identifier || '');
            const id = escapeHtml(rawId);
            const previewSrc = escapeHtml(`${tgPreviewUrl}?account_id=${encodeURIComponent(accountId)}&document_id=${encodeURIComponent(rawId)}`);
            return `
                <div class="emoji-tg-item${exists ? ' is-existing' : ''}" data-tg-item-index="${idx}">
                    <input type="checkbox" data-tg-item-check ${exists ? 'disabled' : 'checked'}>
                    <span class="emoji-tg-item-symbol custom-emoji-preview">
                        <span class="custom-emoji-fallback">${fallback}</span>
                        <img class="custom-emoji-image" data-tg-preview-src="${previewSrc}" alt="" decoding="async">
                    </span>
                    <div class="emoji-tg-item-fields">
                        <input class="input" type="text" data-tg-item-name value="${name}" ${exists ? 'disabled' : ''}>
                        <span class="small muted mono">${id}${exists ? ' · Đã có' : ''}</span>
                    </div>
                </div>
            `;
        }).join('');
        updateTgSelectionCount();
        initTgPreviewLoader();
    }

    async function loadPackItems(packValue) {
        const accountId = tgAccountSelect?.value || '';
        const pack = String(packValue || '').trim();
        if (!pack) {
            setTgFeedback('error', 'Hãy nhập link https://t.me/addemoji/... hoặc tên bộ emoji.');
            return;
        }

        setTgFeedback('', '');
        if (tgLoadPackBtn) tgLoadPackBtn.disabled = true;
        try {
            const url = `${tgPackItemsUrl}?account_id=${encodeURIComponent(accountId)}&pack=${encodeURIComponent(pack)}`;
            const payload = await window.TeleSenderApp.fetchJson(url, { method: 'GET' });
            renderTgItems(payload.items || []);
            setTgFeedback('success', payload.message || 'Đã tải bộ emoji.');
        } catch (error) {
            setTgFeedback('error', error?.message || 'Không thể tải bộ emoji từ Telegram.');
        } finally {
            if (tgLoadPackBtn) tgLoadPackBtn.disabled = false;
        }
    }

    document.querySelectorAll('[data-emoji-tg-import-open]').forEach((btn) => {
        btn.addEventListener('click', openTgImportModal);
    });
    document.querySelectorAll('[data-emoji-tg-import-close]').forEach((btn) => {
        btn.addEventListener('click', closeTgImportModal);
    });

    tgImportModal?.querySelectorAll('[data-tg-tab]').forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
            const activeTab = tabBtn.getAttribute('data-tg-tab');
            tgImportModal.querySelectorAll('[data-tg-tab]').forEach((b) => {
                const isThis = b.getAttribute('data-tg-tab') === activeTab;
                b.className = `button ${isThis ? 'primary' : 'secondary'} sm`;
                b.setAttribute('aria-selected', isThis ? 'true' : 'false');
            });
            tgImportModal.querySelectorAll('[data-tg-panel]').forEach((panel) => {
                panel.hidden = panel.getAttribute('data-tg-panel') !== activeTab;
            });
        });
    });

    tgLoadPackBtn?.addEventListener('click', () => loadPackItems(tgPackInput?.value));

    tgLoadInstalledBtn?.addEventListener('click', async () => {
        const accountId = tgAccountSelect?.value || '';
        setTgFeedback('', '');
        tgLoadInstalledBtn.disabled = true;
        try {
            const payload = await window.TeleSenderApp.fetchJson(`${tgPacksUrl}?account_id=${encodeURIComponent(accountId)}`, { method: 'GET' });
            const packs = Array.isArray(payload.packs) ? payload.packs : [];
            if (tgInstalledPacksBox) {
                tgInstalledPacksBox.hidden = false;
                tgInstalledPacksBox.innerHTML = packs.length === 0
                    ? '<span class="small muted">Chưa có bộ custom emoji nào được cài trên tài khoản này.</span>'
                    : packs.map((p) => `<button type="button" class="button secondary sm" data-tg-pick-pack="${escapeHtml(p.short_name)}">${escapeHtml(p.title)} (${Number(p.count || 0)})</button>`).join('');
            }
        } catch (error) {
            setTgFeedback('error', error?.message || 'Không thể tải danh sách bộ emoji.');
        } finally {
            tgLoadInstalledBtn.disabled = false;
        }
    });

    tgInstalledPacksBox?.addEventListener('click', (event) => {
        const btn = event.target instanceof Element ? event.target.closest('[data-tg-pick-pack]') : null;
        if (!btn) return;
        const shortName = btn.getAttribute('data-tg-pick-pack') || '';
        if (tgPackInput) tgPackInput.value = shortName;
        loadPackItems(shortName);
    });

    tgScanSavedBtn?.addEventListener('click', async () => {
        const accountId = tgAccountSelect?.value || '';
        setTgFeedback('', '');
        tgScanSavedBtn.disabled = true;
        try {
            const payload = await window.TeleSenderApp.fetchJson(`${tgSavedScanUrl}?account_id=${encodeURIComponent(accountId)}`, { method: 'GET' });
            renderTgItems(payload.items || []);
            setTgFeedback('success', payload.message || 'Đã quét Saved Messages.');
        } catch (error) {
            setTgFeedback('error', error?.message || 'Không thể quét Saved Messages.');
        } finally {
            tgScanSavedBtn.disabled = false;
        }
    });

    tgItemsGrid?.addEventListener('change', (event) => {
        if (event.target instanceof Element && event.target.matches('[data-tg-item-check]')) {
            updateTgSelectionCount();
        }
    });

    tgSelectNewBtn?.addEventListener('click', () => {
        tgItemsGrid?.querySelectorAll('[data-tg-item-check]:not(:disabled)').forEach((cb) => { cb.checked = true; });
        updateTgSelectionCount();
    });

    tgDeselectAllBtn?.addEventListener('click', () => {
        tgItemsGrid?.querySelectorAll('[data-tg-item-check]').forEach((cb) => { cb.checked = false; });
        updateTgSelectionCount();
    });

    tgSubmitBtn?.addEventListener('click', async () => {
        const selected = [];
        tgItemsGrid?.querySelectorAll('[data-tg-item-index]').forEach((row) => {
            const cb = row.querySelector('[data-tg-item-check]');
            if (!cb || !cb.checked || cb.disabled) return;
            const idx = Number(row.getAttribute('data-tg-item-index'));
            const item = tgLoadedItems[idx];
            if (!item) return;
            const nameInput = row.querySelector('[data-tg-item-name]');
            selected.push({
                name: String(nameInput?.value || item.suggested_name || '').trim(),
                emoji_identifier: item.emoji_identifier,
                fallback_emoji: item.fallback_emoji,
            });
        });

        if (selected.length === 0) return;

        tgSubmitBtn.disabled = true;
        try {
            const formData = new FormData();
            formData.append('_token', csrfToken);
            formData.append('items', JSON.stringify(selected));
            const payload = await window.TeleSenderApp.fetchJson(tgImportUrl, {
                method: 'POST',
                body: formData,
            });
            closeTgImportModal();
            window.TeleSenderApp.showFlash('success', payload.message || 'Đã import custom emoji từ Telegram.');
            await window.TeleSenderApp.refreshRegions(['[data-live-region="custom-emojis-shell"]']);
        } catch (error) {
            setTgFeedback('error', error?.message || 'Không thể import emoji từ Telegram.');
        } finally {
            updateTgSelectionCount();
        }
    });
})();
});
</script>
