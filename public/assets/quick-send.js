(function () {
    const template = document.getElementById('quick_send_template');
    const openButtons = document.querySelectorAll('[data-quick-send-open]');
    if (!template || !window.TeleSenderCrudModal || !window.TeleSenderApp || openButtons.length === 0) return;

    const bootstrapUrl = document.body.dataset.quickSendBootstrap;
    let data = null;

    function escapeHtml(value) {
        return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }

    function savedMessageType(type) {
        return ({
            photo: ['Ảnh', 'fa-regular fa-image'],
            video: ['Video', 'fa-solid fa-video'],
            animation: ['Ảnh động', 'fa-regular fa-file-video'],
            document: ['Tài liệu', 'fa-regular fa-file'],
            audio: ['Âm thanh', 'fa-solid fa-music'],
            voice: ['Tin nhắn thoại', 'fa-solid fa-microphone'],
            video_note: ['Video tròn', 'fa-solid fa-circle-play'],
            sticker: ['Sticker', 'fa-regular fa-note-sticky'],
        })[String(type || '')] || ['Văn bản', 'fa-solid fa-align-left'];
    }

    function savedMessageCard(message) {
        const [typeLabel, typeIcon] = savedMessageType(message.media_type);
        const preview = message.message_text || `[${typeLabel}]`;

        return `<button type="button" class="quick-saved-card" data-saved-id="${message.telegram_message_id}">
            <span class="quick-saved-type ${message.media_type ? 'has-media' : 'text-only'}"><i class="${typeIcon}" aria-hidden="true"></i>${escapeHtml(typeLabel)}</span>
            <strong>${escapeHtml(preview)}</strong>
            <small><i class="fa-regular fa-clock" aria-hidden="true"></i>${escapeHtml(message.telegram_created_at || '')}</small>
            <span class="quick-saved-selected"><i class="fa-solid fa-check" aria-hidden="true"></i>Đã chọn</span>
        </button>`;
    }

    function openWizard() {
        const fragment = template.content.cloneNode(true);
        const form = fragment.querySelector('[data-quick-send-form]');
        window.TeleSenderCrudModal.open({
            title: 'Quick Send',
            description: 'Một luồng ngắn để chọn đích, nội dung và thời điểm gửi.',
            size: 'xl',
            content: fragment,
        });
        bind(form);
    }

    async function bind(form) {
        let step = 1;
        const accountSelect = form.querySelector('[data-quick-account]');
        const targets = form.querySelector('[data-quick-targets]');
        const safety = form.querySelector('[data-quick-safety]');
        const templateSelect = form.querySelector('[data-quick-template]');
        const savedList = form.querySelector('[data-quick-saved-list]');
        const sourceInput = form.querySelector('[data-quick-source-message]');

        function account() { return data?.accounts.find((item) => String(item.id) === accountSelect.value); }
        function mode() { return form.querySelector('input[name="content_mode"]:checked')?.value || 'text'; }
        function selectedTargets() { return [...form.querySelectorAll('input[name="telegram_group_ids[]"]:checked')]; }

        function renderAccount() {
            const selected = account();
            const groups = (data?.groups || []).filter((item) => String(item.telegram_account_id) === accountSelect.value);
            targets.innerHTML = groups.length ? groups.map((group) => {
                const enabled = group.is_active && group.can_post;
                const subtitle = group.topic_title || (enabled ? 'Sẵn sàng gửi' : (group.permission_reason || 'Không thể chọn'));
                return `<label class="quick-target-card ${enabled ? '' : 'is-disabled'}"><input type="checkbox" name="telegram_group_ids[]" value="${group.id}" ${enabled ? '' : 'disabled'}><span><strong>${escapeHtml(group.title)}</strong><small>${escapeHtml(subtitle)}</small></span><i class="fa-solid ${enabled ? 'fa-circle-check' : 'fa-circle-xmark'}"></i></label>`;
            }).join('') : '<div class="muted">Account này chưa có đích gửi nào.</div>';
            safety.innerHTML = selected ? `<div><span class="quick-send-kicker">${escapeHtml(selected.safety_mode_label)}</span><strong>${selected.hourly_count}/${selected.hourly_limit ?? '∞'} lượt giờ · ${selected.daily_count}/${selected.daily_limit ?? '∞'} lượt ngày</strong></div><div class="small muted">Khoảng cách tối thiểu ${selected.min_gap_minutes} phút${selected.circuit_breaker_active ? ' · Circuit breaker đang bật' : ''}${selected.cooldown_until ? ' · Có cooldown gần nhất' : ''}</div>` : '';
            templateSelect.innerHTML = '<option value="">Chọn mẫu</option>' + (data?.templates || []).filter((item) => item.is_active && (item.mode !== 'forward' || String(item.source_account_id) === accountSelect.value)).map((item) => `<option value="${item.id}">${escapeHtml(item.name)}${item.mode === 'forward' ? ' · Forward' : ''}</option>`).join('');
            sourceInput.value = '';
            savedList.innerHTML = '<div class="muted">Bấm “Tải tin” để xem Saved Messages.</div>';
        }

        function showStep(nextStep) {
            step = Math.max(1, Math.min(3, nextStep));
            form.querySelectorAll('[data-quick-pane]').forEach((pane) => { pane.hidden = Number(pane.dataset.quickPane) !== step; });
            form.querySelectorAll('[data-quick-step-target]').forEach((button) => button.classList.toggle('is-active', Number(button.dataset.quickStepTarget) <= step));
            form.querySelector('[data-quick-back]').hidden = step === 1;
            form.querySelector('[data-quick-next]').hidden = step === 3;
            form.querySelector('[data-quick-submit]').hidden = step !== 3;
            form.querySelector('[data-quick-footer-note]').textContent = step === 1
                ? 'Chọn account và ít nhất một đích gửi.'
                : (step === 2 ? 'Chọn một nguồn nội dung để tiếp tục.' : 'Lượt gửi sẽ đi qua scheduler và safety policy.');
            if (step === 3) renderReview();
            form.closest('.crud-modal-body')?.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function validateStep() {
            if (step === 1 && (!accountSelect.value || selectedTargets().length === 0)) return 'Chọn account và ít nhất một đích gửi.';
            if (step === 2 && mode() === 'text' && !form.elements.body.value.trim()) return 'Nhập nội dung cần gửi.';
            if (step === 2 && mode() === 'template' && !templateSelect.value) return 'Chọn một mẫu tin nhắn.';
            if (step === 2 && mode() === 'saved' && !sourceInput.value) return 'Chọn một tin nhắn trong Saved Messages.';
            return '';
        }

        function renderReview() {
            const selected = account();
            const targetNames = selectedTargets().map((input) => input.closest('label')?.querySelector('strong')?.textContent || '').filter(Boolean);
            const modeLabels = { text: 'Nội dung soạn nhanh', template: 'Mẫu có sẵn', saved: 'Forward Saved Messages' };
            form.querySelector('[data-quick-review]').innerHTML = `<div><span>Account</span><strong>${escapeHtml(selected?.name || '')}</strong></div><div><span>Đích gửi (${targetNames.length})</span><strong>${escapeHtml(targetNames.join(', '))}</strong></div><div><span>Nội dung</span><strong>${escapeHtml(modeLabels[mode()] || '')}</strong></div><div><span>Cơ chế</span><strong>Xếp hàng đợi và chính sách an toàn tránh spam</strong></div>`;
        }

        accountSelect.addEventListener('change', renderAccount);
        form.querySelectorAll('input[name="content_mode"]').forEach((radio) => radio.addEventListener('change', () => {
            form.querySelectorAll('[data-quick-content-panel]').forEach((panel) => { panel.hidden = panel.dataset.quickContentPanel !== mode(); });
        }));
        form.querySelectorAll('input[name="delivery_timing"]').forEach((radio) => radio.addEventListener('change', () => {
            form.querySelector('[data-quick-scheduled-field]').hidden = radio.value !== 'scheduled' || !radio.checked;
        }));
        form.querySelector('[data-quick-next]').addEventListener('click', () => {
            const error = validateStep();
            if (error) return window.TeleSenderApp.setFormFeedback(form, 'error', error);
            window.TeleSenderApp.setFormFeedback(form, 'error', '');
            showStep(step + 1);
        });
        form.querySelector('[data-quick-back]').addEventListener('click', () => showStep(step - 1));
        form.querySelectorAll('[data-quick-step-target]').forEach((button) => button.addEventListener('click', () => {
            const target = Number(button.dataset.quickStepTarget);
            if (target < step) showStep(target);
        }));
        form.querySelector('[data-quick-load-saved]').addEventListener('click', async (event) => {
            if (!accountSelect.value) return window.TeleSenderApp.setFormFeedback(form, 'error', 'Chọn account trước khi tải Saved Messages.');
            const button = event.currentTarget;
            button.disabled = true;
            savedList.innerHTML = '<div class="muted">Đang tải Saved Messages...</div>';
            try {
                const payload = await window.TeleSenderApp.fetchJson(`${document.body.dataset.savedMessagesUrl}?account_id=${encodeURIComponent(accountSelect.value)}&limit=30`);
                savedList.innerHTML = payload.messages.length ? payload.messages.map(savedMessageCard).join('') : '<div class="muted">Saved Messages chưa có nội dung phù hợp.</div>';
            } catch (error) { savedList.innerHTML = `<div class="form-feedback error">${escapeHtml(error.message || 'Không tải được Saved Messages.')}</div>`; }
            finally { button.disabled = false; }
        });
        savedList.addEventListener('click', (event) => {
            const card = event.target.closest('[data-saved-id]');
            if (!card) return;
            savedList.querySelectorAll('[data-saved-id]').forEach((item) => item.classList.remove('is-selected'));
            card.classList.add('is-selected');
            sourceInput.value = card.dataset.savedId;
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const scheduled = form.querySelector('input[name="delivery_timing"]:checked')?.value === 'scheduled';
            if (scheduled && !form.elements.scheduled_at.value) return window.TeleSenderApp.setFormFeedback(form, 'error', 'Chọn thời điểm hẹn gửi.');
            try {
                const payload = await window.TeleSenderApp.submitAjaxForm(form, { reloadOnSuccess: false, showSuccessFlash: false });
                window.TeleSenderCrudModal.close();
                window.TeleSenderApp.showToast('success', payload.message);
            } catch (_) {}
        });

        try {
            data = data || await window.TeleSenderApp.fetchJson(bootstrapUrl);
            accountSelect.innerHTML = '<option value="">Chọn account</option>' + data.accounts.filter((item) => item.is_active && item.session_status === 'active').map((item) => `<option value="${item.id}">${escapeHtml(item.name)}</option>`).join('');
        } catch (error) {
            window.TeleSenderApp.setFormFeedback(form, 'error', error.message || 'Không tải được dữ liệu Quick Send.');
        }
    }

    openButtons.forEach((button) => button.addEventListener('click', openWizard));
})();
