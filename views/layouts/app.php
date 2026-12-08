<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="app-asset-version" content="<?= e(app_asset_version()) ?>" data-version-url="<?= e(url('/system/asset-version')) ?>">
    <title><?= e($title ?? config('app.name')) ?></title>
    <script>
    (function () {
        var root = document.documentElement;
        var storageKey = 'tele_sender_theme';
        var theme = 'light';

        try {
            var stored = localStorage.getItem(storageKey);
            if (stored === 'dark' || stored === 'light') {
                theme = stored;
            } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                theme = 'dark';
            }
        } catch (error) {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                theme = 'dark';
            }
        }

        root.setAttribute('data-theme', theme);
    })();
    </script>
    <link rel="stylesheet" href="<?= e(asset('app.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('telecampaign-theme.min.css')) ?>">
    <?php if (is_active_path('/accounts')): ?>
        <link rel="stylesheet" href="<?= e(asset('telegram-qr.min.css')) ?>">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<?php
$currentUser = auth()->user() ?? [];
$userName = (string) ($currentUser['name'] ?? '');
$userEmail = (string) ($currentUser['email'] ?? '');
$userInitial = $userName !== '' ? mb_strtoupper(mb_substr($userName, 0, 1)) : 'U';
$isSuperAdmin = user_is_super_admin($currentUser);
$daysRemaining = user_days_remaining($currentUser);
$systemSettings = system_settings_map();
$footerText = trim((string) ($systemSettings['footer_text'] ?? ''));
$supportName = trim((string) ($systemSettings['support_contact_name'] ?? ''));
$supportValue = trim((string) ($systemSettings['support_contact_value'] ?? ''));
$supportExtra = trim((string) ($systemSettings['support_contact_extra'] ?? ''));
$supportHref = support_contact_href($supportValue);
$hasFooterMeta = $footerText !== '' || $supportName !== '' || $supportValue !== '' || $supportExtra !== '';
$notificationUnreadCount = 0;
try {
    $notificationUnreadCount = (new App\Models\UserNotification())->unreadCount((int) ($currentUser['id'] ?? 0));
} catch (Throwable) {
    $notificationUnreadCount = 0;
}
$pendingMigrationsCount = 0;
if ($isSuperAdmin) {
    try {
        $pendingMigrationsCount = (new App\Services\MigrationService(app()->db()->pdo()))->pendingCount();
    } catch (Throwable) {
        $pendingMigrationsCount = 0;
    }
}

if ($isSuperAdmin) {
    $subscriptionBadgeClass = 'info';
    $subscriptionBadgeText = user_subscription_label($currentUser);
} elseif ($daysRemaining === null) {
    $subscriptionBadgeClass = 'success';
    $subscriptionBadgeText = 'Không giới hạn sử dụng';
} elseif ($daysRemaining <= 0) {
    $subscriptionBadgeClass = 'danger';
    $subscriptionBadgeText = 'Đã hết hạn sử dụng';
} elseif ($daysRemaining < 5) {
    $subscriptionBadgeClass = 'danger';
    $subscriptionBadgeText = 'Còn ' . $daysRemaining . ' ngày sử dụng';
} else {
    $subscriptionBadgeClass = 'success';
    $subscriptionBadgeText = 'Còn ' . $daysRemaining . ' ngày sử dụng';
}
?>
<body class="app-layout tc-theme" data-quick-send-bootstrap="<?= e(url('/quick-send/bootstrap')) ?>" data-saved-messages-url="<?= e(url('/accounts/saved-messages')) ?>">
    <div class="ambient-canvas" aria-hidden="true">
        <span class="ambient-blob ambient-blob-primary"></span>
        <span class="ambient-blob ambient-blob-secondary"></span>
        <span class="ambient-blob ambient-blob-tertiary"></span>
        <span class="ambient-grid"></span>
        <span class="ambient-noise"></span>
    </div>

    <?php require base_path('views/partials/quick-send.php'); ?>
    <div class="shell">
        <button class="sidebar-overlay" type="button" data-sidebar-close aria-label="Đóng menu"></button>

        <aside class="sidebar" id="app_sidebar">
            <div class="sidebar-brand">
                <div class="sidebar-brand-main">
                    <div class="brand-badge">TS</div>
                    <div class="brand-copy">
                        <h1><?= e(config('app.name')) ?></h1>
                    </div>
                </div>
                <div class="sidebar-brand-actions">
                    <button class="theme-toggle" type="button" data-theme-toggle aria-label="Chuyển giao diện" title="Chuyển giao diện">
                        <i class="fa-solid fa-moon" data-theme-icon aria-hidden="true"></i>
                        <span class="sr-only">Chuyển giao diện</span>
                    </button>
                    <button class="sidebar-toggle sidebar-toggle-desktop" type="button" data-sidebar-toggle aria-label="Thu gọn menu">
                        <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="sidebar-navigation">
                <div class="sidebar-section-label">Điều hướng</div>

                <nav class="nav">
                <a class="nav-link <?= is_active_path('/') ? 'active' : '' ?>" href="<?= e(url('/')) ?>" title="Tổng quan">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-gauge-high"></i></span>
                    <span class="nav-text">Tổng quan</span>
                </a>
                <a class="nav-link <?= is_active_path('/accounts') ? 'active' : '' ?>" href="<?= e(url('/accounts')) ?>" title="Tài khoản">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-user-group"></i></span>
                    <span class="nav-text">Tài khoản</span>
                </a>
                <a class="nav-link <?= is_active_path('/groups') ? 'active' : '' ?>" href="<?= e(url('/groups')) ?>" title="Nhóm">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-users"></i></span>
                    <span class="nav-text">Nhóm</span>
                </a>
                <a class="nav-link <?= is_active_path('/labels') ? 'active' : '' ?>" href="<?= e(url('/labels')) ?>" title="Nhãn">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-tags"></i></span>
                    <span class="nav-text">Nhãn</span>
                </a>
                <a class="nav-link <?= is_active_path('/custom-emojis') ? 'active' : '' ?>" href="<?= e(url('/custom-emojis')) ?>" title="Emoji tùy chỉnh">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-regular fa-face-smile"></i></span>
                    <span class="nav-text">Emoji tùy chỉnh</span>
                </a>
                <a class="nav-link <?= is_active_path('/templates') ? 'active' : '' ?>" href="<?= e(url('/templates')) ?>" title="Mẫu tin nhắn">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-file-lines"></i></span>
                    <span class="nav-text">Mẫu tin nhắn</span>
                </a>
                <a class="nav-link <?= is_active_path('/schedules') ? 'active' : '' ?>" href="<?= e(url('/schedules')) ?>" title="Lịch gửi">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-regular fa-calendar-days"></i></span>
                    <span class="nav-text">Lịch gửi</span>
                </a>
                <a class="nav-link <?= is_active_path('/logs') ? 'active' : '' ?>" href="<?= e(url('/logs')) ?>" title="Nhật ký">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-clock-rotate-left"></i></span>
                    <span class="nav-text">Nhật ký</span>
                </a>
                <a class="nav-link <?= is_active_path('/notifications') ? 'active' : '' ?>" href="<?= e(url('/notifications')) ?>" title="Thông báo">
                    <span class="nav-icon" aria-hidden="true"><i class="fa-regular fa-bell"></i></span>
                    <span class="nav-text">Thông báo<?= $notificationUnreadCount > 0 ? ' (' . e((string) $notificationUnreadCount) . ')' : '' ?></span>
                </a>
                <?php if (!$isSuperAdmin): ?>
                    <a class="nav-link <?= is_active_path('/billing') ? 'active' : '' ?>" href="<?= e(url('/billing')) ?>" title="Gia hạn gói">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-credit-card"></i></span>
                        <span class="nav-text">Gia hạn gói</span>
                    </a>
                <?php endif; ?>
                </nav>

                <?php if ($isSuperAdmin): ?>
                    <div class="sidebar-section-label">Quản trị</div>
                    <nav class="nav nav-admin">
                    <a class="nav-link <?= is_active_path('/admin/inbox') ? 'active' : '' ?>" href="<?= e(url('/admin/inbox')) ?>" title="Hội thoại Telegram">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-regular fa-comments"></i></span>
                        <span class="nav-text">Hội thoại Telegram</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/users') ? 'active' : '' ?>" href="<?= e(url('/admin/users')) ?>" title="Admin con">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-user-shield"></i></span>
                        <span class="nav-text">Admin con</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/subscriptions') ? 'active' : '' ?>" href="<?= e(url('/admin/subscriptions')) ?>" title="Hạn sử dụng">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-regular fa-hourglass-half"></i></span>
                        <span class="nav-text">Hạn sử dụng</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/plans') ? 'active' : '' ?>" href="<?= e(url('/admin/plans')) ?>" title="Gói dịch vụ">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
                        <span class="nav-text">Gói dịch vụ</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/payments') ? 'active' : '' ?>" href="<?= e(url('/admin/payments')) ?>" title="Thanh toán SePay">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-money-check-dollar"></i></span>
                        <span class="nav-text">Thanh toán SePay</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/settings') ? 'active' : '' ?>" href="<?= e(url('/admin/settings')) ?>" title="Cấu hình hệ thống">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-sliders"></i></span>
                        <span class="nav-text">Cấu hình hệ thống</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/safety') ? 'active' : '' ?>" href="<?= e(url('/admin/safety')) ?>" title="Giám sát an toàn">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
                        <span class="nav-text">Giám sát an toàn</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/workers') ? 'active' : '' ?>" href="<?= e(url('/admin/workers')) ?>" title="Theo dõi worker">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-gears"></i></span>
                        <span class="nav-text">Worker</span>
                    </a>
                    <a class="nav-link <?= is_active_path('/admin/migrations') ? 'active' : '' ?>" href="<?= e(url('/admin/migrations')) ?>" title="Migration database">
                        <span class="nav-icon" aria-hidden="true"><i class="fa-solid fa-database"></i></span>
                        <span class="nav-text">Migration<?= $pendingMigrationsCount > 0 ? ' (' . e((string) $pendingMigrationsCount) . ')' : '' ?></span>
                    </a>
                    </nav>
                <?php endif; ?>
            </div>

            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <div class="sidebar-user-avatar"><?= e($userInitial) ?></div>
                    <div class="sidebar-user-copy">
                        <strong><?= e($userName) ?></strong>
                        <div class="small muted"><?= e($userEmail) ?></div>
                        <div class="sidebar-user-meta">
                            <?php if ($isSuperAdmin): ?>
                                <span class="badge <?= e($subscriptionBadgeClass) ?>"><?= e($subscriptionBadgeText) ?></span>
                            <?php else: ?>
                                <a class="badge <?= e($subscriptionBadgeClass) ?>" href="<?= e(url('/billing')) ?>" style="text-decoration:none;"><?= e($subscriptionBadgeText) ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button class="button secondary sidebar-logout" type="submit">
                        <span class="sidebar-logout-icon" aria-hidden="true"><i class="fa-solid fa-right-from-bracket"></i></span>
                        <span class="sidebar-logout-text">Đăng xuất</span>
                    </button>
                </form>
            </div>
        </aside>

        <main class="main">
            <header class="mobile-topbar">
                <div class="mobile-topbar-brand">
                    <div class="brand-badge small">TS</div>
                    <div class="mobile-topbar-copy">
                        <strong><?= e(config('app.name')) ?></strong>
                        <span>Bảng điều khiển</span>
                    </div>
                </div>
                <div class="mobile-topbar-actions">
                    <button class="theme-toggle" type="button" data-theme-toggle aria-label="Chuyển giao diện" title="Chuyển giao diện">
                        <i class="fa-solid fa-moon" data-theme-icon aria-hidden="true"></i>
                        <span class="sr-only">Chuyển giao diện</span>
                    </button>
                    <button class="sidebar-toggle sidebar-toggle-mobile" type="button" data-sidebar-toggle aria-controls="app_sidebar" aria-expanded="false" aria-label="Mở menu">
                        <i class="fa-solid fa-bars" aria-hidden="true"></i>
                    </button>
                </div>
            </header>

            <div class="main-content">
                <?= $content ?>
            </div>

            <footer class="app-footer">
                <div class="app-footer-inner">

                    <?php if ($hasFooterMeta): ?>
                        <div class="app-footer-meta">
                            <?php if ($footerText !== ''): ?>
                                <div class="app-footer-copy">
                                    <span class="app-footer-icon" aria-hidden="true"><i class="fa-regular fa-life-ring"></i></span>
                                    <span><?= nl2br(e($footerText)) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($supportName !== '' || $supportValue !== '' || $supportExtra !== ''): ?>
                                <div class="app-footer-contact">
                                    <span class="app-footer-contact-icon" aria-hidden="true"><i class="fa-brands fa-telegram"></i></span>
                                    <strong><?= e($supportName !== '' ? $supportName : 'Liên hệ hỗ trợ') ?></strong>
                                    <?php if ($supportValue !== ''): ?>
                                        <?php if ($supportHref !== null): ?>
                                            <a href="<?= e($supportHref) ?>" target="_blank" rel="noreferrer"><?= e($supportValue) ?></a>
                                        <?php else: ?>
                                            <span><?= e($supportValue) ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($supportExtra !== ''): ?>
                                        <span class="app-footer-extra"><?= e($supportExtra) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </footer>
        </main>
    </div>

    <div class="toast-stack" id="app_toast_stack" aria-live="polite" aria-atomic="true">
        <?php if ($success = flash('success')): ?>
            <div class="toast success" role="status">
                <div class="toast-icon" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
                <div class="toast-content">
                    <strong class="toast-title">Thành công</strong>
                    <div class="toast-message"><?= e($success) ?></div>
                </div>
                <button class="toast-dismiss" type="button" data-toast-close aria-label="Đóng thông báo">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
                <div class="toast-progress" aria-hidden="true">
                    <div class="toast-progress-bar" data-toast-progress-bar></div>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error = flash('error')): ?>
            <div class="toast error" role="alert">
                <div class="toast-icon" aria-hidden="true"><i class="fa-solid fa-circle-exclamation"></i></div>
                <div class="toast-content">
                    <strong class="toast-title">Có lỗi xảy ra</strong>
                    <div class="toast-message"><?= e($error) ?></div>
                </div>
                <button class="toast-dismiss" type="button" data-toast-close aria-label="Đóng thông báo">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
                <div class="toast-progress" aria-hidden="true">
                    <div class="toast-progress-bar" data-toast-progress-bar></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="app-modal" id="app_modal" hidden aria-hidden="true">
        <div class="app-modal-backdrop" data-app-modal-close></div>
        <div class="app-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="app_modal_title">
            <div class="app-modal-head">
                <div>
                    <h2 class="app-modal-title" id="app_modal_title">Xác nhận</h2>
                </div>
                <button class="app-modal-dismiss" type="button" data-app-modal-close aria-label="Đóng popup">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="app-modal-body" id="app_modal_body"></div>
            <div class="app-modal-actions">
                <button class="button secondary" type="button" id="app_modal_cancel">Hủy</button>
                <button class="button danger" type="button" id="app_modal_confirm">Xác nhận</button>
            </div>
        </div>
    </div>

    <div class="crud-modal" id="crud_modal" hidden aria-hidden="true">
        <div class="crud-modal-backdrop" data-crud-modal-close></div>
        <div class="crud-modal-dialog" id="crud_modal_dialog" data-size="lg" role="dialog" aria-modal="true" aria-labelledby="crud_modal_title" tabindex="-1">
            <div class="crud-modal-head">
                <div class="crud-modal-copy">
                    <h2 class="crud-modal-title" id="crud_modal_title">Biểu mẫu</h2>
                    <p class="crud-modal-description" id="crud_modal_description" hidden></p>
                </div>
                <button class="crud-modal-dismiss" type="button" data-crud-modal-close aria-label="Đóng popup">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="crud-modal-body" id="crud_modal_body"></div>
        </div>
    </div>

    <script src="<?= e(asset('theme.js')) ?>" defer></script>
    <script src="<?= e(asset('quick-send.js')) ?>" defer></script>
    <script src="<?= e(asset('app-update.js')) ?>" defer></script>
    <script src="<?= e(asset('app-shell.js')) ?>"></script>
</body>
</html>
