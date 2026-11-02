(function () {
    const meta = document.querySelector('meta[name="app-asset-version"]');

    if (!(meta instanceof HTMLMetaElement)) {
        return;
    }

    const currentVersion = String(meta.content || '').trim();
    const versionUrl = String(meta.dataset.versionUrl || '').trim();

    if (!currentVersion || !versionUrl || typeof window.fetch !== 'function') {
        return;
    }

    const checkInterval = 60 * 1000;
    const dirtyAttribute = 'data-app-update-dirty';
    let checkInFlight = false;
    let updateAvailable = false;
    let reloadScheduled = false;
    let submitting = false;
    let pendingVersion = '';

    function isEditable(element) {
        if (!(element instanceof HTMLElement)) {
            return false;
        }

        return element.matches('input:not([type="hidden"]):not([type="button"]):not([type="submit"]), textarea, select, [contenteditable="true"]');
    }

    function markFormDirty(event) {
        const target = event.target;

        if (!(target instanceof Element) || !isEditable(target)) {
            return;
        }

        const form = target.closest('form');
        if (form instanceof HTMLFormElement) {
            const method = String(form.getAttribute('method') || 'get').toLowerCase();
            if (method === 'get' && !target.matches('[contenteditable="true"]')) {
                return;
            }

            form.setAttribute(dirtyAttribute, '1');
        }
    }

    function pageHasUnsavedWork() {
        if (document.querySelector(`form[${dirtyAttribute}="1"]`)) {
            return true;
        }

        if (isEditable(document.activeElement)) {
            const activeForm = document.activeElement.closest('form');
            if (!(activeForm instanceof HTMLFormElement) || String(activeForm.getAttribute('method') || 'get').toLowerCase() !== 'get') {
                return true;
            }
        }

        return Boolean(
            document.body.classList.contains('modal-open')
            || document.querySelector('.app-modal:not([hidden]), .crud-modal:not([hidden])')
        );
    }

    function showUpdateNotice() {
        if (document.getElementById('app_update_notice')) {
            return;
        }

        const notice = document.createElement('div');
        notice.className = 'app-update-notice';
        notice.id = 'app_update_notice';
        notice.setAttribute('role', 'status');
        notice.setAttribute('aria-live', 'polite');

        const copy = document.createElement('div');
        copy.className = 'app-update-notice-copy';

        const title = document.createElement('strong');
        title.textContent = 'Có phiên bản mới';

        const message = document.createElement('span');
        message.textContent = 'Hãy lưu nội dung đang nhập trước khi cập nhật để tránh mất thay đổi.';

        const button = document.createElement('button');
        button.className = 'button primary app-update-notice-button';
        button.type = 'button';
        button.textContent = 'Cập nhật ngay';
        button.addEventListener('click', () => {
            if (pageHasUnsavedWork() && !window.confirm('Trang có thể đang chứa nội dung chưa lưu. Bạn vẫn muốn cập nhật ngay?')) {
                return;
            }

            window.location.reload();
        });

        copy.appendChild(title);
        copy.appendChild(message);
        notice.appendChild(copy);
        notice.appendChild(button);
        document.body.appendChild(notice);
    }

    function activateUpdate() {
        if (updateAvailable) {
            return;
        }

        updateAvailable = true;

        if (document.visibilityState === 'visible' && !submitting && !pageHasUnsavedWork()) {
            reloadScheduled = true;
            window.setTimeout(() => {
                if (!pageHasUnsavedWork() && !submitting) {
                    window.location.reload();
                    return;
                }

                reloadScheduled = false;
                showUpdateNotice();
            }, 800);
            return;
        }

        showUpdateNotice();
    }

    async function checkForUpdate() {
        if (checkInFlight || updateAvailable || document.visibilityState === 'hidden') {
            return;
        }

        checkInFlight = true;

        try {
            const separator = versionUrl.includes('?') ? '&' : '?';
            const response = await fetch(`${versionUrl}${separator}_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();
            const nextVersion = String(payload && payload.version ? payload.version : '').trim();

            if (nextVersion && nextVersion !== currentVersion) {
                if (pendingVersion === nextVersion) {
                    activateUpdate();
                } else {
                    pendingVersion = nextVersion;
                    window.setTimeout(checkForUpdate, 3000);
                }
            } else {
                pendingVersion = '';
            }
        } catch (error) {
            // A failed background check must not interrupt the current page.
        } finally {
            checkInFlight = false;
        }
    }

    document.addEventListener('input', markFormDirty, true);
    document.addEventListener('change', markFormDirty, true);
    document.addEventListener('submit', () => {
        submitting = true;
        window.setTimeout(() => {
            submitting = false;

            if (updateAvailable && !reloadScheduled) {
                showUpdateNotice();
            }
        }, 30000);
    }, true);

    document.addEventListener('app:form:saved', (event) => {
        const form = event.detail && event.detail.form;
        if (form instanceof HTMLFormElement) {
            form.removeAttribute(dirtyAttribute);
        }

        submitting = false;

        if (updateAvailable && !pageHasUnsavedWork()) {
            window.setTimeout(() => window.location.reload(), 800);
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            checkForUpdate();
        }
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            checkForUpdate();
        }
    });

    window.setTimeout(checkForUpdate, 15000);
    window.setInterval(checkForUpdate, checkInterval);
})();
