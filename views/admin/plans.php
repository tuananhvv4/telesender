<?php

declare(strict_types=1);

$plans = $plans ?? [];
$planRecords = [];

foreach ($plans as $plan) {
    $planRecords[(int) $plan['id']] = [
        'id' => (int) $plan['id'],
        'code' => (string) ($plan['code'] ?? ''),
        'name' => (string) ($plan['name'] ?? ''),
        'description' => (string) ($plan['description'] ?? ''),
        'price_vnd' => (int) ($plan['price_vnd'] ?? 0),
        'duration_days' => (int) ($plan['duration_days'] ?? 30),
        'max_telegram_accounts' => $plan['max_telegram_accounts'] !== null ? (int) $plan['max_telegram_accounts'] : null,
        'max_schedule_jobs' => $plan['max_schedule_jobs'] !== null ? (int) $plan['max_schedule_jobs'] : null,
        'sort_order' => (int) ($plan['sort_order'] ?? 0),
        'is_active' => (int) ($plan['is_active'] ?? 0) === 1,
    ];
}
?>
<section class="stack page-shell page-admin-plans">
    <header class="tc-page-intro tc-page-intro-compact">
        <div class="tc-page-intro-copy">
            <div class="tc-eyebrow"><span></span>Subscription Plans</div>
            <h1>Quản lý gói dịch vụ</h1>
            <p>Thiết lập giá tiền, thời hạn và hạn mức tài khoản Telegram / lịch gửi cho từng gói tự thanh toán.</p>
        </div>
        <div class="tc-page-actions">
            <button class="button primary" type="button" id="open_plan_create">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                Tạo gói mới
            </button>
        </div>
    </header>

    <section class="panel listing-panel tc-list-panel" data-live-region="admin-plans-panel">
        <script type="application/json" data-plan-records><?= json_encode($planRecords, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
        <div class="panel-header">
            <h2 class="panel-title">Danh sách gói (<?= e((string) count($plans)) ?>)</h2>
        </div>
        <div class="panel-body admin-user-list listing-body">
            <?php foreach ($plans as $plan): ?>
                <?php
                $isActive = (int) ($plan['is_active'] ?? 0) === 1;
                $accLimit = $plan['max_telegram_accounts'] === null ? 'Không giới hạn' : (string) $plan['max_telegram_accounts'];
                $schLimit = $plan['max_schedule_jobs'] === null ? 'Không giới hạn' : (string) $plan['max_schedule_jobs'];
                ?>
                <article class="admin-user-card">
                    <div class="admin-user-head">
                        <div class="admin-user-title">
                            <strong><?= e((string) $plan['name']) ?></strong>
                            <div class="small muted">Mã: <?= e((string) $plan['code']) ?> · Thứ tự: <?= e((string) $plan['sort_order']) ?></div>
                        </div>
                        <div class="inline-actions">
                            <span class="badge <?= $isActive ? 'success' : 'warning' ?>"><?= $isActive ? 'Đang mở bán' : 'Đang ẩn' ?></span>
                            <span class="badge info"><?= e(fmt_vnd((int) $plan['price_vnd'])) ?> / <?= e((string) $plan['duration_days']) ?> ngày</span>
                        </div>
                    </div>

                    <?php if (!empty($plan['description'])): ?>
                        <div class="small muted" style="margin-top: 8px;"><?= nl2br(e((string) $plan['description'])) ?></div>
                    <?php endif; ?>

                    <div class="admin-user-stats">
                        <div class="admin-mini-stat">
                            <span>Giá gói</span>
                            <strong><?= e(fmt_vnd((int) $plan['price_vnd'])) ?></strong>
                        </div>
                        <div class="admin-mini-stat">
                            <span>Thời hạn</span>
                            <strong><?= e((string) $plan['duration_days']) ?> ngày</strong>
                        </div>
                        <div class="admin-mini-stat">
                            <span>Tối đa TK Telegram</span>
                            <strong><?= e($accLimit) ?></strong>
                        </div>
                        <div class="admin-mini-stat">
                            <span>Tối đa lịch gửi</span>
                            <strong><?= e($schLimit) ?></strong>
                        </div>
                    </div>

                    <div class="inline-actions">
                        <button class="button secondary sm" type="button" data-plan-edit="<?= e((string) $plan['id']) ?>">Sửa gói</button>
                        <form method="post" action="<?= e(url('/admin/plans/toggle')) ?>" data-ajax-form data-ajax-refresh="admin-plans-panel">
                            <?= csrf_field() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $plan['id']) ?>">
                            <button class="button secondary sm" type="submit"><?= $isActive ? 'Tạm ẩn gói' : 'Mở bán lại' ?></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($plans === []): ?>
                <div class="muted">Chưa có gói dịch vụ nào. Bấm nút <strong>Tạo gói mới</strong> ở góc trên bên phải để thêm gói đầu tiên.</div>
            <?php endif; ?>
        </div>
    </section>
</section>

<template id="plan_form_template">
    <form class="form-grid" method="post" action="<?= e(url('/admin/plans')) ?>" data-loading-text="Đang lưu...">
        <?= csrf_field() ?>
        <div class="form-feedback" data-form-feedback hidden></div>
        <div class="admin-form-grid">
            <div class="field">
                <label for="plan_modal_code">Mã gói (chữ in hoa, số, _ hoặc -)</label>
                <input class="input mono" id="plan_modal_code" type="text" name="code" placeholder="BASIC_30D" required>
            </div>
            <div class="field">
                <label for="plan_modal_name">Tên gói</label>
                <input class="input" id="plan_modal_name" type="text" name="name" placeholder="Gói Cơ bản 30 ngày" required>
            </div>
            <div class="field">
                <label for="plan_modal_price">Giá gói (VND)</label>
                <input class="input" id="plan_modal_price" type="number" min="1000" step="1000" name="price_vnd" placeholder="150000" required>
            </div>
            <div class="field">
                <label for="plan_modal_days">Thời hạn (ngày)</label>
                <input class="input" id="plan_modal_days" type="number" min="1" name="duration_days" value="30" required>
            </div>
            <div class="field">
                <label for="plan_modal_acc">Giới hạn TK Telegram (trống = không giới hạn)</label>
                <input class="input" id="plan_modal_acc" type="number" min="0" name="max_telegram_accounts" placeholder="5">
            </div>
            <div class="field">
                <label for="plan_modal_sch">Giới hạn lịch gửi (trống = không giới hạn)</label>
                <input class="input" id="plan_modal_sch" type="number" min="0" name="max_schedule_jobs" placeholder="20">
            </div>
            <div class="field">
                <label for="plan_modal_sort">Thứ tự sắp xếp</label>
                <input class="input" id="plan_modal_sort" type="number" name="sort_order" value="0">
            </div>
            <div class="field" style="display:flex;align-items:flex-end;">
                <label class="chip" style="display:inline-flex;align-items:center;gap:8px;">
                    <input id="plan_modal_active" type="checkbox" name="is_active" value="1" checked>
                    Mở bán gói này
                </label>
            </div>
        </div>
        <div class="field">
            <label for="plan_modal_desc">Mô tả ngắn</label>
            <textarea class="textarea" id="plan_modal_desc" name="description" rows="2" placeholder="Phù hợp cho 1-5 tài khoản Telegram..."></textarea>
        </div>
        <div class="actions">
            <button class="button primary" type="submit" data-loading-text="Đang lưu...">Lưu gói</button>
            <button class="button secondary" type="button" data-crud-modal-close>Hủy</button>
        </div>
    </form>
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
(function () {
    const template = document.getElementById('plan_form_template');
    const createButton = document.getElementById('open_plan_create');
    const createUrl = <?= json_encode(url('/admin/plans'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const updateUrl = <?= json_encode(url('/admin/plans/update'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    let planRecords = window.TeleSenderApp?.readJsonScript('[data-plan-records]', {}) || {};

    if (!template || !window.TeleSenderCrudModal || !window.TeleSenderApp) {
        return;
    }

    function buildForm(mode, planId) {
        const fragment = template.content.cloneNode(true);
        const wrapper = document.createElement('div');
        wrapper.appendChild(fragment);

        const form = wrapper.querySelector('form');
        const codeInput = wrapper.querySelector('#plan_modal_code');
        const nameInput = wrapper.querySelector('#plan_modal_name');
        const priceInput = wrapper.querySelector('#plan_modal_price');
        const daysInput = wrapper.querySelector('#plan_modal_days');
        const accInput = wrapper.querySelector('#plan_modal_acc');
        const schInput = wrapper.querySelector('#plan_modal_sch');
        const sortInput = wrapper.querySelector('#plan_modal_sort');
        const activeInput = wrapper.querySelector('#plan_modal_active');
        const descInput = wrapper.querySelector('#plan_modal_desc');

        if (!form || !codeInput || !nameInput || !priceInput || !daysInput || !accInput || !schInput || !sortInput || !activeInput || !descInput) {
            return null;
        }

        if (mode === 'edit') {
            const record = planRecords[String(planId)] || null;
            if (!record) {
                window.TeleSenderApp.showFlash('error', 'Không tìm thấy dữ liệu gói để chỉnh sửa.');
                return null;
            }

            form.action = updateUrl;
            codeInput.value = record.code || '';
            nameInput.value = record.name || '';
            priceInput.value = String(record.price_vnd ?? '');
            daysInput.value = String(record.duration_days ?? 30);
            accInput.value = record.max_telegram_accounts === null || record.max_telegram_accounts === undefined ? '' : String(record.max_telegram_accounts);
            schInput.value = record.max_schedule_jobs === null || record.max_schedule_jobs === undefined ? '' : String(record.max_schedule_jobs);
            sortInput.value = String(record.sort_order ?? 0);
            activeInput.checked = Boolean(record.is_active);
            descInput.value = record.description || '';

            const idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'plan_id';
            idField.value = String(record.id || '');
            form.prepend(idField);
        } else {
            form.action = createUrl;
            activeInput.checked = true;
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            await window.TeleSenderApp.submitAjaxForm(form, {
                closeCrudModalOnSuccess: true,
                refreshRegionsOnSuccess: ['[data-live-region="admin-plans-panel"]'],
            });
        });

        return wrapper;
    }

    function openPlanModal(mode, planId = null) {
        const formWrap = buildForm(mode, planId);
        if (!formWrap) {
            return;
        }

        window.TeleSenderCrudModal.open({
            title: mode === 'edit' ? 'Cập nhật gói dịch vụ' : 'Tạo gói dịch vụ mới',
            description: mode === 'edit'
                ? 'Chỉnh lại giá tiền, thời hạn hoặc hạn mức tài khoản / lịch gửi của gói.'
                : 'Thiết lập thông tin gói để admin con có thể tự chọn và thanh toán qua SePay.',
            size: 'lg',
            content: formWrap,
        });
    }

    if (createButton) {
        createButton.addEventListener('click', () => {
            openPlanModal('create');
        });
    }

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-plan-edit]') : null;
        if (!button) {
            return;
        }
        openPlanModal('edit', button.getAttribute('data-plan-edit'));
    });

    document.addEventListener('app:regions:refreshed', () => {
        planRecords = window.TeleSenderApp.readJsonScript('[data-plan-records]', {});
    });
})();
});
</script>
