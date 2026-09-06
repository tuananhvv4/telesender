(function () {
    const openButton = document.getElementById('open_forward_create');
    const template = document.getElementById('forward_template_editor');
    if (!openButton || !template || !window.TeleSenderCrudModal || !window.TeleSenderApp) return;

    const escapeHtml = (value) => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');

    const savedMessageType = (type) => ({
        photo: ['Ảnh', 'fa-regular fa-image'],
        video: ['Video', 'fa-solid fa-video'],
        animation: ['Ảnh động', 'fa-regular fa-file-video'],
        document: ['Tài liệu', 'fa-regular fa-file'],
        audio: ['Âm thanh', 'fa-solid fa-music'],
        voice: ['Tin nhắn thoại', 'fa-solid fa-microphone'],
        video_note: ['Video tròn', 'fa-solid fa-circle-play'],
        sticker: ['Sticker', 'fa-regular fa-note-sticky'],
    }[String(type || '')] || ['Văn bản', 'fa-solid fa-align-left']);

    const savedMessageCard = (message) => {
        const [typeLabel, typeIcon] = savedMessageType(message.media_type);
        const preview = message.message_text || `[${typeLabel}]`;

        return `<button type="button" class="quick-saved-card" data-forward-select="${message.telegram_message_id}">
            <span class="quick-saved-type ${message.media_type ? 'has-media' : 'text-only'}"><i class="${typeIcon}" aria-hidden="true"></i>${escapeHtml(typeLabel)}</span>
            <strong>${escapeHtml(preview)}</strong>
            <small><i class="fa-regular fa-clock" aria-hidden="true"></i>${escapeHtml(message.telegram_created_at || '')}</small>
            <span class="quick-saved-selected"><i class="fa-solid fa-check" aria-hidden="true"></i>Đã chọn</span>
        </button>`;
    };

    openButton.addEventListener('click', () => {
        const fragment = template.content.cloneNode(true);
        const form = fragment.querySelector('[data-forward-template-form]');
        window.TeleSenderCrudModal.open({
            title: 'Tạo mẫu từ Saved Messages',
            description: 'Forward nguyên bản nội dung đã lưu, không tải media về máy chủ.',
            size: 'xl',
            content: fragment,
        });
        const account = form.querySelector('[data-forward-account]');
        const list = form.querySelector('[data-forward-list]');
        const messageId = form.querySelector('[data-forward-message-id]');

        form.querySelector('[data-forward-load]').addEventListener('click', async (event) => {
            if (!account.value) return window.TeleSenderApp.setFormFeedback(form, 'error', 'Hãy chọn account nguồn.');
            event.currentTarget.disabled = true;
            list.innerHTML = '<div class="muted">Đang tải Saved Messages...</div>';
            try {
                const payload = await window.TeleSenderApp.fetchJson(`${document.body.dataset.savedMessagesUrl}?account_id=${encodeURIComponent(account.value)}&limit=30`);
                list.innerHTML = payload.messages.length ? payload.messages.map(savedMessageCard).join('') : '<div class="muted">Saved Messages chưa có nội dung phù hợp.</div>';
            } catch (error) {
                list.innerHTML = `<div class="form-feedback error">${escapeHtml(error.message || 'Không tải được Saved Messages.')}</div>`;
            } finally {
                event.currentTarget.disabled = false;
            }
        });
        list.addEventListener('click', (event) => {
            const item = event.target.closest('[data-forward-select]');
            if (!item) return;
            list.querySelectorAll('[data-forward-select]').forEach((card) => card.classList.remove('is-selected'));
            item.classList.add('is-selected');
            messageId.value = item.dataset.forwardSelect;
        });
        account.addEventListener('change', () => {
            messageId.value = '';
            list.innerHTML = '<div class="muted">Bấm “Tải Saved Messages” để chọn nội dung.</div>';
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!messageId.value) return window.TeleSenderApp.setFormFeedback(form, 'error', 'Hãy chọn một tin nhắn nguồn.');
            try {
                await window.TeleSenderApp.submitAjaxForm(form, {
                    closeCrudModalOnSuccess: true,
                    refreshRegionsOnSuccess: ['[data-live-region="templates-panel"]'],
                });
            } catch (_) {}
        });
    });
})();
