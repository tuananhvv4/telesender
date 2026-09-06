<button class="quick-send-launcher" type="button" data-quick-send-open>
    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
    <span>Gửi nhanh</span>
</button>

<template id="quick_send_template">
    <form class="quick-send" action="<?= e(url('/quick-send')) ?>" method="post" data-quick-send-form>
        <?= csrf_field() ?>
        <div class="form-feedback" data-form-feedback hidden></div>
        <div class="quick-send-stepper" aria-label="Các bước gửi nhanh">
            <button type="button" class="quick-send-step is-active" data-quick-step-target="1"><span>1</span>Đích gửi</button>
            <button type="button" class="quick-send-step" data-quick-step-target="2"><span>2</span>Nội dung</button>
            <button type="button" class="quick-send-step" data-quick-step-target="3"><span>3</span>Xác nhận</button>
        </div>

        <section class="quick-send-pane" data-quick-pane="1">
            <div class="quick-send-pane-head">
                <span class="quick-send-kicker">Bước 1</span>
                <h3>Chọn account và nơi sẽ nhận tin</h3>
                <p>Chỉ các nhóm, kênh và topic đang bật, có quyền đăng mới được chọn.</p>
            </div>
            <div class="field">
                <label>Tài khoản Telegram</label>
                <select class="select" name="telegram_account_id" required data-quick-account>
                    <option value="">Đang tải dữ liệu...</option>
                </select>
            </div>
            <div class="quick-safety-card" data-quick-safety></div>
            <div class="field">
                <label>Đích gửi</label>
                <div class="quick-target-grid" data-quick-targets></div>
            </div>
        </section>

        <section class="quick-send-pane" data-quick-pane="2" hidden>
            <div class="quick-send-pane-head">
                <span class="quick-send-kicker">Bước 2</span>
                <h3>Chọn cách lấy nội dung</h3>
                <p>Soạn nhanh, dùng mẫu có sẵn hoặc forward nguyên bản từ Saved Messages.</p>
            </div>
            <div class="quick-mode-grid">
                <label class="quick-mode-card"><input type="radio" name="content_mode" value="text" checked><i class="fa-solid fa-pen-nib"></i><strong>Soạn nhanh</strong><span>Nhập nội dung mới</span></label>
                <label class="quick-mode-card"><input type="radio" name="content_mode" value="template"><i class="fa-solid fa-file-lines"></i><strong>Mẫu có sẵn</strong><span>Dùng lại template</span></label>
                <label class="quick-mode-card"><input type="radio" name="content_mode" value="saved"><i class="fa-solid fa-bookmark"></i><strong>Saved Messages</strong><span>Forward cả media</span></label>
            </div>
            <div data-quick-content-panel="text">
                <div class="field"><label>Nội dung</label><textarea class="textarea" name="body" rows="8" placeholder="Nhập nội dung cần gửi..."></textarea></div>
                <input type="hidden" name="parse_mode" value="HTML">
            </div>
            <div data-quick-content-panel="template" hidden>
                <div class="field"><label>Mẫu tin nhắn</label><select class="select" name="message_template_id" data-quick-template><option value="">Chọn mẫu</option></select></div>
            </div>
            <div data-quick-content-panel="saved" hidden>
                <div class="quick-saved-head">
                    <span class="small muted">Tin nhắn lấy trực tiếp từ Saved Messages của account đã chọn.</span>
                    <button class="button secondary sm" type="button" data-quick-load-saved><i class="fa-solid fa-rotate"></i> Tải tin</button>
                </div>
                <input type="hidden" name="source_message_id" data-quick-source-message>
                <div class="quick-saved-grid" data-quick-saved-list><div class="muted">Bấm “Tải tin” để xem Saved Messages.</div></div>
            </div>
        </section>

        <section class="quick-send-pane" data-quick-pane="3" hidden>
            <div class="quick-send-pane-head">
                <span class="quick-send-kicker">Bước 3</span>
                <h3>Kiểm tra trước khi xếp hàng</h3>
                <p>“Gửi ngay” có nghĩa là đưa vào hàng đợi; safety policy vẫn có thể giãn thời gian.</p>
            </div>
            <div class="quick-review" data-quick-review></div>
            <div class="quick-timing-grid">
                <label class="quick-mode-card"><input type="radio" name="delivery_timing" value="now" checked><i class="fa-solid fa-bolt"></i><strong>Gửi ngay</strong><span>Xếp hàng từ bây giờ</span></label>
                <label class="quick-mode-card"><input type="radio" name="delivery_timing" value="scheduled"><i class="fa-regular fa-clock"></i><strong>Hẹn giờ một lần</strong><span>Chạy đúng một lượt</span></label>
            </div>
            <div class="field" data-quick-scheduled-field hidden>
                <label>Thời điểm gửi</label>
                <input class="input" type="datetime-local" name="scheduled_at">
                <input type="hidden" name="timezone" value="<?= e((string) config('app.timezone', 'Asia/Ho_Chi_Minh')) ?>">
            </div>
        </section>

        <div class="quick-send-footer">
            <button class="button secondary" type="button" data-quick-back hidden>Quay lại</button>
            <span class="small muted" data-quick-footer-note>Chọn account và ít nhất một đích gửi.</span>
            <button class="button primary" type="button" data-quick-next>Tiếp tục</button>
            <button class="button primary" type="submit" data-quick-submit data-loading-text="Đang xếp hàng..." hidden>Xếp hàng gửi</button>
        </div>
    </form>
</template>
