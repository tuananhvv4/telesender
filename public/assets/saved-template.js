(function () {
    const openButton = document.getElementById('open_forward_create');
    const template = document.getElementById('forward_template_editor');
    if (!openButton || !template || !window.TeleSenderCrudModal || !window.TeleSenderApp) return;

    const escapeHtml = (value) => String(value ?? '')
        .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    const savedMessageType = (type) => ({
        photo: ['Ảnh', 'fa-regular fa-image'], video: ['Video', 'fa-solid fa-video'],
        animation: ['Ảnh động', 'fa-regular fa-file-video'], document: ['Tài liệu', 'fa-regular fa-file'],
        audio: ['Âm thanh', 'fa-solid fa-music'], voice: ['Tin nhắn thoại', 'fa-solid fa-microphone'],
        video_note: ['Video tròn', 'fa-solid fa-circle-play'], sticker: ['Sticker', 'fa-regular fa-note-sticky'],
    }[String(type || '')] || ['Văn bản', 'fa-solid fa-align-left']);
    const formatBytes = (value) => {
        const bytes = Number(value);
        if (!Number.isFinite(bytes) || bytes <= 0) return '';
        const units = ['B', 'KB', 'MB', 'GB'];
        const unit = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
        const amount = bytes / (1024 ** unit);
        return `${amount >= 10 || unit === 0 ? amount.toFixed(0) : amount.toFixed(1)} ${units[unit]}`;
    };
    const formatDate = (value) => {
        if (!value) return '';
        const parsed = new Date(String(value).replace(' ', 'T') + 'Z');
        return Number.isNaN(parsed.getTime()) ? String(value) : new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(parsed);
    };
    const savedMessageCard = (message) => {
        const [typeLabel, typeIcon] = savedMessageType(message.media_type);
        return `<button type="button" class="quick-saved-card" data-forward-select="${Number(message.telegram_message_id)}" aria-pressed="false">
            <span class="quick-saved-type ${message.media_type ? 'has-media' : 'text-only'}"><i class="${typeIcon}" aria-hidden="true"></i>${escapeHtml(typeLabel)}</span>
            <strong>${escapeHtml(message.message_text || `[${typeLabel}]`)}</strong>
            <small><i class="fa-regular fa-clock" aria-hidden="true"></i>${escapeHtml(formatDate(message.telegram_created_at))}</small>
            <span class="quick-saved-selected"><i class="fa-solid fa-check" aria-hidden="true"></i>Đã chọn</span>
        </button>`;
    };

    openButton.addEventListener('click', () => {
        const fragment = template.content.cloneNode(true);
        const form = fragment.querySelector('[data-forward-template-form]');
        const account = form.querySelector('[data-forward-account]');
        const list = form.querySelector('[data-forward-list]');
        const loadButton = form.querySelector('[data-forward-load]');
        const messageId = form.querySelector('[data-forward-message-id]');
        const selectedSection = form.querySelector('[data-forward-selected]');
        const preview = form.querySelector('[data-forward-preview]');
        const meta = form.querySelector('[data-forward-meta]');
        const nameWrap = form.querySelector('[data-forward-name-wrap]');
        const nameInput = form.querySelector('[data-forward-name]');
        const submitButton = form.querySelector('[data-forward-submit]');
        const messages = new Map();
        let nextOffsetId = null;
        let hasMore = false;
        let loading = false;

        const resetSelection = () => {
            messageId.value = '';
            selectedSection.hidden = true;
            nameWrap.hidden = true;
            submitButton.disabled = true;
            preview.textContent = '';
            meta.innerHTML = '';
        };
        const resetMessages = () => { messages.clear(); nextOffsetId = null; hasMore = false; resetSelection(); };
        const renderSelected = (message) => {
            const [typeLabel] = savedMessageType(message.media_type);
            const metadata = [['Loại nội dung', typeLabel], ['Thời gian', formatDate(message.telegram_created_at)], ['Tên tệp', message.media_file_name || ''], ['Dung lượng', formatBytes(message.media_size)]].filter((item) => item[1]);
            preview.innerHTML = `<span class="quick-saved-type ${message.media_type ? 'has-media' : 'text-only'}">${escapeHtml(typeLabel)}</span><p>${escapeHtml(message.message_text || `[${typeLabel}]`)}</p>`;
            meta.innerHTML = metadata.map(([label, value]) => `<div><span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong></div>`).join('');
            selectedSection.hidden = false;
            nameWrap.hidden = false;
            submitButton.disabled = false;
        };
        const renderList = () => {
            const cards = [...messages.values()].map(savedMessageCard).join('');
            list.innerHTML = cards || '<div class="muted">Saved Messages chưa có nội dung phù hợp.</div>';
            if (cards && hasMore) list.insertAdjacentHTML('beforeend', '<div class="tc-forward-load-more"><button class="button secondary sm" type="button" data-forward-load-more>Tải thêm tin nhắn</button></div>');
            if (messageId.value) {
                const active = [...list.querySelectorAll('[data-forward-select]')].find((card) => card.dataset.forwardSelect === messageId.value);
                active?.classList.add('is-selected');
            }
        };
        const loadMessages = async (append = false) => {
            if (!account.value) { window.TeleSenderApp.setFormFeedback(form, 'error', 'Hãy chọn account nguồn.'); account.focus(); return; }
            if (loading) return;
            loading = true; loadButton.disabled = true;
            if (!append) { resetMessages(); list.innerHTML = '<div class="muted">Đang tải tin nhắn đã lưu...</div>'; }
            try {
                const offset = append && nextOffsetId ? `&offset_id=${encodeURIComponent(nextOffsetId)}` : '';
                const payload = await window.TeleSenderApp.fetchJson(`${document.body.dataset.savedMessagesUrl}?account_id=${encodeURIComponent(account.value)}&limit=30${offset}`);
                (payload.messages || []).forEach((message) => messages.set(String(message.telegram_message_id), message));
                nextOffsetId = payload.next_offset_id || null; hasMore = Boolean(payload.has_more && nextOffsetId); renderList();
                window.TeleSenderApp.setFormFeedback(form, 'error', '');
            } catch (error) {
                if (!append) list.innerHTML = `<div class="form-feedback error">${escapeHtml(error.message || 'Không tải được tin nhắn đã lưu.')}</div>`;
                else window.TeleSenderApp.setFormFeedback(form, 'error', error.message || 'Không tải thêm được tin nhắn.');
            } finally { loading = false; loadButton.disabled = false; }
        };
        loadButton.addEventListener('click', () => loadMessages(false));
        list.addEventListener('click', (event) => {
            if (event.target.closest('[data-forward-load-more]')) { loadMessages(true); return; }
            const item = event.target.closest('[data-forward-select]');
            if (!item) return;
            const message = messages.get(String(item.dataset.forwardSelect));
            if (!message) return;
            list.querySelectorAll('[data-forward-select]').forEach((card) => { card.classList.toggle('is-selected', card === item); card.setAttribute('aria-pressed', card === item ? 'true' : 'false'); });
            messageId.value = String(message.telegram_message_id); renderSelected(message);
            selectedSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            window.setTimeout(() => nameInput.focus(), 250);
        });
        account.addEventListener('change', () => { resetMessages(); list.innerHTML = '<div class="muted">Bấm “Tải tin nhắn” để xem Saved Messages.</div>'; });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!messageId.value) { window.TeleSenderApp.setFormFeedback(form, 'error', 'Hãy chọn một tin nhắn nguồn.'); return; }
            try { await window.TeleSenderApp.submitAjaxForm(form, { closeCrudModalOnSuccess: true, refreshRegionsOnSuccess: ['[data-live-region="templates-panel"]'] }); } catch (_) {}
        });
        window.TeleSenderCrudModal.open({ title: 'Tạo mẫu từ Saved Messages', description: 'Chọn nội dung trước; tên mẫu có thể bổ sung sau hoặc để hệ thống tự đặt.', size: 'xl', content: fragment });
        const availableAccounts = [...account.options].filter((option) => option.value && !option.disabled);
        if (availableAccounts.length === 1) { account.value = availableAccounts[0].value; loadMessages(false); } else window.setTimeout(() => account.focus(), 20);
    });
})();
