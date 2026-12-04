    (function () {
        const body = document.body;
        const desktopBreakpoint = window.matchMedia('(min-width: 1181px)');
        const toggles = document.querySelectorAll('[data-sidebar-toggle]');
        const closers = document.querySelectorAll('[data-sidebar-close]');

        function isDesktop() {
            return desktopBreakpoint.matches;
        }

        function syncToggleState() {
            const expanded = body.classList.contains('sidebar-open');
            toggles.forEach((button) => {
                button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            });
        }

        function applyStoredDesktopState() {
            body.classList.remove('sidebar-collapsed');
        }

        function closeMobileSidebar() {
            body.classList.remove('sidebar-open');
            syncToggleState();
        }

        function openMobileSidebar() {
            body.classList.add('sidebar-open');
            syncToggleState();
        }

        function toggleSidebar() {
            if (isDesktop()) {
                return;
            }

            if (body.classList.contains('sidebar-open')) {
                closeMobileSidebar();
            } else {
                openMobileSidebar();
            }
        }

        toggles.forEach((button) => {
            button.addEventListener('click', toggleSidebar);
        });

        closers.forEach((button) => {
            button.addEventListener('click', closeMobileSidebar);
        });

        window.addEventListener('resize', () => {
            if (isDesktop()) {
                closeMobileSidebar();
                applyStoredDesktopState();
            } else {
                body.classList.remove('sidebar-collapsed');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeMobileSidebar();
            }
        });

        applyStoredDesktopState();
        syncToggleState();
    })();

    (function () {
        const body = document.body;
        let openCount = 0;

        window.TeleSenderModalState = {
            lock() {
                openCount += 1;
                body.classList.add('modal-open');
            },
            unlock() {
                openCount = Math.max(0, openCount - 1);

                if (openCount === 0) {
                    body.classList.remove('modal-open');
                }
            },
        };
    })();

    (function () {
        const toastStack = document.getElementById('app_toast_stack');
        const pendingFlashStorageKey = 'tele_sender_pending_flash';
        const toastMeta = {
            success: {
                title: 'Thành công',
                icon: 'fa-solid fa-circle-check',
                role: 'status',
            },
            error: {
                title: 'Có lỗi xảy ra',
                icon: 'fa-solid fa-circle-exclamation',
                role: 'alert',
            },
            info: {
                title: 'Thông báo',
                icon: 'fa-solid fa-circle-info',
                role: 'status',
            },
        };

        function persistFlash(type, message) {
            if (!message) {
                return;
            }

            try {
                sessionStorage.setItem(pendingFlashStorageKey, JSON.stringify({
                    type: type === 'error' ? 'error' : 'success',
                    message: String(message),
                    createdAt: Date.now(),
                }));
            } catch (error) {
                // Ignore storage errors and continue without persisted flash.
            }
        }

        function consumePersistedFlash() {
            try {
                const raw = sessionStorage.getItem(pendingFlashStorageKey);

                if (!raw) {
                    return null;
                }

                sessionStorage.removeItem(pendingFlashStorageKey);

                const parsed = JSON.parse(raw);

                if (!parsed || typeof parsed.message !== 'string' || parsed.message.trim() === '') {
                    return null;
                }

                return {
                    type: parsed.type === 'error' ? 'error' : 'success',
                    message: parsed.message,
                };
            } catch (error) {
                try {
                    sessionStorage.removeItem(pendingFlashStorageKey);
                } catch (cleanupError) {
                    // Ignore cleanup errors.
                }

                return null;
            }
        }

        function removeToastElement(element) {
            if (!(element instanceof HTMLElement) || !element.parentNode) {
                return;
            }

            element.classList.add('is-leaving');
            window.setTimeout(() => {
                if (element.parentNode) {
                    element.remove();
                }
            }, 220);
        }

        function trimToastStack(maxVisible = 4) {
            if (!toastStack) {
                return;
            }

            const visibleToasts = Array.from(toastStack.querySelectorAll('.toast'));

            visibleToasts.slice(maxVisible).forEach((element) => {
                removeToastElement(element);
            });
        }

        function bindToastElement(element) {
            if (!(element instanceof HTMLElement) || element.dataset.toastBound === '1') {
                return;
            }

            element.dataset.toastBound = '1';

            let dismissTimer = null;
            const duration = Number(element.getAttribute('data-toast-duration') || (element.classList.contains('error') ? 5600 : 4200));
            let remaining = duration;
            let startedAt = 0;
            const progressBar = element.querySelector('[data-toast-progress-bar]');

            function syncProgress(ratio, withTransition = false, transitionDuration = 0) {
                if (!(progressBar instanceof HTMLElement)) {
                    return;
                }

                progressBar.style.transition = withTransition ? `transform ${transitionDuration}ms linear` : 'none';
                progressBar.style.transform = `scaleX(${Math.max(0, Math.min(1, ratio))})`;
            }

            function pauseTimer() {
                window.clearTimeout(dismissTimer);

                if (startedAt > 0) {
                    remaining = Math.max(0, remaining - (Date.now() - startedAt));
                    startedAt = 0;
                }

                syncProgress(duration > 0 ? remaining / duration : 0, false);
            }

            const startTimer = () => {
                window.clearTimeout(dismissTimer);
                startedAt = Date.now();

                syncProgress(duration > 0 ? remaining / duration : 0, false);

                if (progressBar instanceof HTMLElement) {
                    progressBar.getBoundingClientRect();
                }

                syncProgress(0, true, remaining);

                dismissTimer = window.setTimeout(() => {
                    removeToastElement(element);
                }, remaining);
            };

            element.querySelectorAll('[data-toast-close]').forEach((button) => {
                button.addEventListener('click', () => {
                    pauseTimer();
                    removeToastElement(element);
                });
            });

            element.addEventListener('mouseenter', () => {
                pauseTimer();
            });

            element.addEventListener('mouseleave', () => {
                if (remaining > 0) {
                    startTimer();
                }
            });

            element.addEventListener('focusin', () => {
                pauseTimer();
            });

            element.addEventListener('focusout', () => {
                if (!element.contains(document.activeElement) && remaining > 0) {
                    startTimer();
                }
            });

            startTimer();
        }

        function createToastElement(type, message) {
            const resolvedType = type === 'error' ? 'error' : (type === 'info' ? 'info' : 'success');
            const meta = toastMeta[resolvedType] || toastMeta.success;
            const element = document.createElement('div');
            const icon = document.createElement('div');
            const content = document.createElement('div');
            const title = document.createElement('strong');
            const body = document.createElement('div');
            const dismiss = document.createElement('button');
            const dismissIcon = document.createElement('i');
            const progress = document.createElement('div');
            const progressBar = document.createElement('div');

            element.className = `toast ${resolvedType}`;
            element.setAttribute('role', meta.role);

            icon.className = 'toast-icon';
            icon.setAttribute('aria-hidden', 'true');
            icon.innerHTML = `<i class="${meta.icon}"></i>`;

            content.className = 'toast-content';

            title.className = 'toast-title';
            title.textContent = meta.title;

            body.className = 'toast-message';
            body.textContent = String(message);

            dismiss.className = 'toast-dismiss';
            dismiss.type = 'button';
            dismiss.setAttribute('data-toast-close', '');
            dismiss.setAttribute('aria-label', 'Đóng thông báo');

            dismissIcon.className = 'fa-solid fa-xmark';
            dismissIcon.setAttribute('aria-hidden', 'true');

            progress.className = 'toast-progress';
            progress.setAttribute('aria-hidden', 'true');

            progressBar.className = 'toast-progress-bar';
            progressBar.setAttribute('data-toast-progress-bar', '');

            dismiss.appendChild(dismissIcon);
            content.appendChild(title);
            content.appendChild(body);
            progress.appendChild(progressBar);
            element.appendChild(icon);
            element.appendChild(content);
            element.appendChild(dismiss);
            element.appendChild(progress);

            return element;
        }

        function showToast(type, message, options = {}) {
            if (!toastStack || !message) {
                return;
            }

            const element = createToastElement(type, message);
            toastStack.prepend(element);
            bindToastElement(element);
            trimToastStack();

            if (options.persist === true) {
                persistFlash(type, message);
            }

            if (options.scrollToTop === true) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        function reloadWithFlash(options = {}) {
            const type = options.type === 'error' ? 'error' : 'success';
            const message = options.message || '';
            const targetUrl = typeof options.url === 'string' && options.url !== '' ? options.url : '';

            if (message !== '') {
                persistFlash(type, message);
            }

            if (targetUrl !== '' && targetUrl !== window.location.href) {
                window.location.assign(targetUrl);
                return;
            }

            window.location.reload();
        }

        function requestAppModal(mode, options = {}) {
            return new Promise((resolve) => {
                const responseEvent = `app:modal:response:${Date.now()}:${Math.random().toString(16).slice(2)}`;
                const handleResponse = (event) => {
                    document.removeEventListener(responseEvent, handleResponse);
                    resolve(Boolean(event.detail?.confirmed));
                };

                document.addEventListener(responseEvent, handleResponse, { once: true });
                document.dispatchEvent(new CustomEvent('app:modal:open', {
                    detail: {
                        mode,
                        options,
                        responseEvent,
                    },
                }));
            });
        }

        function readJsonScript(target, fallback = {}) {
            const element = typeof target === 'string'
                ? document.querySelector(target)
                : target;

            if (!(element instanceof HTMLScriptElement)) {
                return fallback;
            }

            try {
                const raw = element.textContent || '';
                return raw.trim() === '' ? fallback : JSON.parse(raw);
            } catch (error) {
                return fallback;
            }
        }

        function clearFormFeedback(form) {
            const feedback = form.querySelector('[data-form-feedback]');

            if (!feedback) {
                return;
            }

            feedback.hidden = true;
            feedback.textContent = '';
            feedback.className = 'form-feedback';
        }

        function setFormFeedback(form, type, message) {
            const feedback = form.querySelector('[data-form-feedback]');

            if (!feedback) {
                return;
            }

            feedback.hidden = !message;
            feedback.textContent = message || '';
            feedback.className = `form-feedback ${type === 'success' ? 'success' : 'error'}`;
        }

        function setSubmitting(form, isSubmitting) {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
                if (isSubmitting) {
                    if (!button.dataset.originalLabel) {
                        button.dataset.originalLabel = button.textContent;
                    }

                    button.disabled = true;

                    if (button.dataset.loadingText) {
                        button.textContent = button.dataset.loadingText;
                    }

                    return;
                }

                button.disabled = false;

                if (button.dataset.originalLabel) {
                    button.textContent = button.dataset.originalLabel;
                }
            });
        }

        async function fetchJson(url, options = {}) {
            const headers = new Headers(options.headers || {});

            if (!headers.has('Accept')) {
                headers.set('Accept', 'application/json');
            }

            headers.set('X-Requested-With', 'XMLHttpRequest');

            const response = await fetch(url, {
                ...options,
                headers,
            });
            const raw = await response.text();
            let payload = {};

            if (raw.trim() !== '') {
                try {
                    payload = JSON.parse(raw);
                } catch (error) {
                    throw {
                        ok: false,
                        message: 'Máy chủ trả về dữ liệu không hợp lệ.',
                        status: response.status || 500,
                    };
                }
            }

            if (!response.ok || payload.ok === false) {
                throw {
                    ...payload,
                    ok: false,
                    status: Number(payload.status || response.status || 500),
                    message: payload.message || 'Yêu cầu thất bại.',
                };
            }

            return payload;
        }

        async function fetchHtmlDocument(url = window.location.href) {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'Accept': 'text/html,application/xhtml+xml',
                },
                cache: 'no-store',
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error('Không thể tải lại dữ liệu trang hiện tại.');
            }

            const raw = await response.text();
            return new DOMParser().parseFromString(raw, 'text/html');
        }

        async function refreshRegions(selectors, options = {}) {
            const uniqueSelectors = Array.from(new Set(
                (Array.isArray(selectors) ? selectors : [selectors])
                    .map((selector) => String(selector || '').trim())
                    .filter(Boolean)
            ));

            if (uniqueSelectors.length === 0) {
                return;
            }

            const nextDocument = await fetchHtmlDocument(options.url || window.location.href);

            uniqueSelectors.forEach((selector) => {
                const currentElement = document.querySelector(selector);
                const nextElement = nextDocument.querySelector(selector);

                if (!currentElement || !nextElement) {
                    throw new Error(`Không tìm thấy vùng cần làm mới: ${selector}`);
                }

                currentElement.replaceWith(nextElement);
            });

            document.dispatchEvent(new CustomEvent('app:regions:refreshed', {
                detail: {
                    selectors: uniqueSelectors,
                },
            }));
        }

        async function submitAjaxForm(form, options = {}) {
            clearFormFeedback(form);
            setSubmitting(form, true);

            try {
                const payload = await fetchJson(form.action, {
                    method: String(form.method || 'POST').toUpperCase(),
                    body: new FormData(form),
                });

                if (typeof options.onSuccess === 'function') {
                    await options.onSuccess(payload, form);
                }

                if (typeof options.closeOnSuccess === 'function') {
                    await options.closeOnSuccess(payload, form);
                }

                if (options.closeCrudModalOnSuccess === true) {
                    window.TeleSenderCrudModal?.close();
                }

                if (Array.isArray(options.refreshRegionsOnSuccess) && options.refreshRegionsOnSuccess.length > 0) {
                    try {
                        await refreshRegions(options.refreshRegionsOnSuccess, {
                            url: options.refreshUrl || window.location.href,
                        });

                        if (payload.message && options.showSuccessFlash !== false) {
                            showToast('success', payload.message);
                        }
                    } catch (refreshError) {
                        reloadWithFlash({
                            type: 'success',
                            message: options.successMessage || payload.message || '',
                            url: options.redirectUrl || payload.redirect || '',
                        });
                    }
                } else if (options.reloadOnSuccess === true || (options.reloadOnSuccess !== false && typeof options.onSuccess !== 'function')) {
                    reloadWithFlash({
                        type: 'success',
                        message: options.successMessage || payload.message || '',
                        url: options.redirectUrl || payload.redirect || '',
                    });
                } else if (payload.message && options.showSuccessFlash !== false) {
                    showToast('success', payload.message);
                }

                document.dispatchEvent(new CustomEvent('app:form:saved', {
                    detail: { form },
                }));

                return payload;
            } catch (error) {
                const payload = error && typeof error === 'object' ? error : {};
                const status = Number(payload.status || 0);
                const message = payload.message || 'Không thể xử lý yêu cầu này.';

                if (payload.redirect && [401, 403, 419].includes(status)) {
                    showToast('error', message);
                    window.setTimeout(() => {
                        window.location.href = String(payload.redirect);
                    }, 500);
                    return null;
                }

                if (typeof options.onError === 'function') {
                    await options.onError(payload, form);
                } else {
                    if (form.querySelector('[data-form-feedback]')) {
                        setFormFeedback(form, 'error', message);
                    } else {
                        showToast('error', message);
                    }
                }

                return null;
            } finally {
                setSubmitting(form, false);
            }
        }

        function resolveRefreshRegionSelectors(rawValue) {
            return String(rawValue || '')
                .split(',')
                .map((value) => value.trim())
                .filter(Boolean)
                .map((value) => {
                    if (value.startsWith('[') || value.startsWith('#') || value.startsWith('.')) {
                        return value;
                    }

                    return `[data-live-region="${value}"]`;
                });
        }

        async function confirmAjaxAction(form) {
            if (!(form instanceof HTMLFormElement)) {
                return false;
            }

            const forceInput = form.querySelector('[data-force-send-input]');

            if (forceInput instanceof HTMLInputElement) {
                forceInput.value = '0';
            }

            if (form.getAttribute('data-ajax-risk-confirm') === '1') {
                const message = form.getAttribute('data-risk-message') || '';

                if (message !== '') {
                    const confirmed = await requestAppModal('confirm', {
                        title: form.getAttribute('data-ajax-confirm-title') || 'Xác nhận thao tác',
                        message: message + '\n\nNếu tiếp tục, hệ thống sẽ ép gửi ngay và chỉ bỏ qua giới hạn nội bộ hoặc giãn cách mềm ở lần bấm này.',
                        confirmText: form.getAttribute('data-ajax-confirm-text') || 'Vẫn tiếp tục',
                        cancelText: form.getAttribute('data-ajax-cancel-text') || 'Hủy',
                        confirmClass: form.getAttribute('data-ajax-confirm-class') || 'danger',
                    });

                    if (confirmed && forceInput instanceof HTMLInputElement) {
                        forceInput.value = '1';
                    }

                    return confirmed;
                }
            }

            const confirmMessage = form.getAttribute('data-ajax-confirm-message') || '';

            if (confirmMessage !== '') {
                return requestAppModal(form.getAttribute('data-ajax-confirm-mode') || 'confirm', {
                    title: form.getAttribute('data-ajax-confirm-title') || 'Xác nhận thao tác',
                    message: confirmMessage,
                    confirmText: form.getAttribute('data-ajax-confirm-text') || 'Xác nhận',
                    cancelText: form.getAttribute('data-ajax-cancel-text') || 'Hủy',
                    confirmClass: form.getAttribute('data-ajax-confirm-class') || 'danger',
                });
            }

            return true;
        }

        document.addEventListener('submit', async (event) => {
            const form = event.target instanceof HTMLFormElement ? event.target : null;

            if (!form || !form.matches('[data-ajax-form]')) {
                return;
            }

            event.preventDefault();

            const confirmed = await confirmAjaxAction(form);

            if (!confirmed) {
                return;
            }

            const refreshRegions = resolveRefreshRegionSelectors(form.getAttribute('data-ajax-refresh'));

            await submitAjaxForm(form, {
                closeCrudModalOnSuccess: form.getAttribute('data-ajax-close-crud-modal') === '1',
                refreshRegionsOnSuccess: refreshRegions.length > 0 ? refreshRegions : undefined,
                reloadOnSuccess: refreshRegions.length === 0,
                showSuccessFlash: form.getAttribute('data-ajax-success-flash') !== '0',
            });
        });

        toastStack?.querySelectorAll('.toast').forEach((element) => {
            bindToastElement(element);
        });

        const pendingFlash = consumePersistedFlash();

        if (pendingFlash) {
            showToast(pendingFlash.type, pendingFlash.message);
        }

        window.TeleSenderApp = {
            clearFormFeedback,
            fetchJson,
            readJsonScript,
            refreshRegions,
            reloadWithFlash,
            requestModal: requestAppModal,
            setFormFeedback,
            showFlash: showToast,
            showToast,
            submitAjaxForm,
        };
    })();

    (function () {
        const body = document.body;
        const modalRoot = document.getElementById('app_modal');
        const modalTitle = document.getElementById('app_modal_title');
        const modalBody = document.getElementById('app_modal_body');
        const cancelButton = document.getElementById('app_modal_cancel');
        const confirmButton = document.getElementById('app_modal_confirm');
        const closeButtons = document.querySelectorAll('[data-app-modal-close]');
        let resolver = null;
        let responseEventName = null;
        let activeMode = 'confirm';

        if (!modalRoot || !modalTitle || !modalBody || !cancelButton || !confirmButton) {
            return;
        }

        function cleanup(result) {
            modalRoot.hidden = true;
            modalRoot.setAttribute('aria-hidden', 'true');
            window.TeleSenderModalState?.unlock();

            if (responseEventName) {
                document.dispatchEvent(new CustomEvent(responseEventName, {
                    detail: {
                        confirmed: result === true,
                        result: result,
                    },
                }));
                responseEventName = null;
            }

            if (resolver) {
                const resolve = resolver;
                resolver = null;
                resolve(result);
            }
        }

        function openModal(options, mode) {
            activeMode = mode;
            responseEventName = options.responseEvent || null;
            modalTitle.textContent = options.title || (mode === 'alert' ? 'Thông báo' : 'Xác nhận');
            modalBody.textContent = options.message || '';

            cancelButton.hidden = mode === 'alert';
            cancelButton.textContent = options.cancelText || 'Hủy';

            confirmButton.textContent = options.confirmText || (mode === 'alert' ? 'Đã hiểu' : 'Xác nhận');
            confirmButton.className = `button ${options.confirmClass || (mode === 'alert' ? 'primary' : 'danger')}`;

            modalRoot.hidden = false;
            modalRoot.setAttribute('aria-hidden', 'false');
            window.TeleSenderModalState?.lock();

            setTimeout(() => {
                confirmButton.focus();
            }, 10);

            return new Promise((resolve) => {
                resolver = resolve;
            });
        }

        document.addEventListener('app:modal:open', (event) => {
            const detail = event.detail || {};
            const options = detail.options || {};
            options.responseEvent = detail.responseEvent || null;
            openModal(options, detail.mode === 'alert' ? 'alert' : 'confirm');
        });

        cancelButton.addEventListener('click', () => {
            cleanup(false);
        });

        confirmButton.addEventListener('click', () => {
            cleanup(true);
        });

        closeButtons.forEach((button) => {
            button.addEventListener('click', () => {
                cleanup(false);
            });
        });

        document.addEventListener('keydown', (event) => {
            if (modalRoot.hidden) {
                return;
            }

            if (event.key === 'Escape') {
                cleanup(false);
            }

            if (event.key === 'Enter' && activeMode === 'alert') {
                cleanup(true);
            }
        });

    })();

    (function () {
        const body = document.body;
        const modalRoot = document.getElementById('crud_modal');
        const modalDialog = document.getElementById('crud_modal_dialog');
        const modalTitle = document.getElementById('crud_modal_title');
        const modalDescription = document.getElementById('crud_modal_description');
        const modalBody = document.getElementById('crud_modal_body');
        let activeOnClose = null;
        let previouslyFocusedElement = null;

        const focusableSelector = [
            'a[href]',
            'button:not([disabled])',
            'input:not([type="hidden"]):not([disabled])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            '[tabindex]:not([tabindex="-1"])',
        ].join(',');

        if (!modalRoot || !modalDialog || !modalTitle || !modalDescription || !modalBody) {
            return;
        }

        function closeModal() {
            modalRoot.hidden = true;
            modalRoot.setAttribute('aria-hidden', 'true');
            modalDialog.dataset.size = 'lg';
            modalBody.innerHTML = '';
            modalDescription.hidden = true;
            modalDescription.textContent = '';
            window.TeleSenderModalState?.unlock();

            if (typeof activeOnClose === 'function') {
                activeOnClose();
            }

            activeOnClose = null;

            if (previouslyFocusedElement instanceof HTMLElement && document.contains(previouslyFocusedElement)) {
                previouslyFocusedElement.focus();
            }

            previouslyFocusedElement = null;
            document.dispatchEvent(new CustomEvent('app:crud-modal:closed'));
        }

        function openModal(options = {}) {
            modalTitle.textContent = options.title || 'Biểu mẫu';
            modalDescription.textContent = options.description || '';
            modalDescription.hidden = !options.description;
            modalDialog.toggleAttribute('aria-describedby', Boolean(options.description));

            if (options.description) {
                modalDialog.setAttribute('aria-describedby', modalDescription.id);
            }

            modalDialog.dataset.size = options.size || 'lg';
            modalBody.innerHTML = '';

            if (options.content instanceof Node) {
                modalBody.appendChild(options.content);
            } else if (typeof options.content === 'string') {
                modalBody.innerHTML = options.content;
            }

            modalBody.scrollTop = 0;

            activeOnClose = typeof options.onClose === 'function' ? options.onClose : null;
            previouslyFocusedElement = document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;

            modalRoot.hidden = false;
            modalRoot.setAttribute('aria-hidden', 'false');
            window.TeleSenderModalState?.lock();

            window.setTimeout(() => {
                const focusTarget = modalBody.querySelector(`[autofocus], ${focusableSelector}`)
                    || modalDialog.querySelector(focusableSelector);

                if (focusTarget instanceof HTMLElement) {
                    focusTarget.focus();
                }
            }, 10);

            document.dispatchEvent(new CustomEvent('app:crud-modal:opened', {
                detail: {
                    body: modalBody,
                    dialog: modalDialog,
                },
            }));
        }

        modalRoot.addEventListener('click', (event) => {
            const target = event.target instanceof Element
                ? event.target.closest('[data-crud-modal-close]')
                : null;

            if (target) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (modalRoot.hidden) {
                return;
            }

            if (event.key === 'Escape') {
                closeModal();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const focusableElements = [...modalDialog.querySelectorAll(focusableSelector)]
                .filter((element) => element instanceof HTMLElement && element.offsetParent !== null);

            if (focusableElements.length === 0) {
                event.preventDefault();
                modalDialog.focus();
                return;
            }

            const firstElement = focusableElements[0];
            const lastElement = focusableElements[focusableElements.length - 1];

            if (event.shiftKey && document.activeElement === firstElement) {
                event.preventDefault();
                lastElement.focus();
            } else if (!event.shiftKey && document.activeElement === lastElement) {
                event.preventDefault();
                firstElement.focus();
            }
        });

        window.TeleSenderCrudModal = {
            open: openModal,
            close: closeModal,
            getBody() {
                return modalBody;
            },
            isOpen() {
                return modalRoot.hidden === false;
            },
        };
    })();
