<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\BillingController;
use App\Controllers\CustomEmojiController;
use App\Controllers\DashboardController;
use App\Controllers\ExpiredAccessController;
use App\Controllers\LabelController;
use App\Controllers\LogController;
use App\Controllers\MessageTemplateController;
use App\Controllers\NotificationController;
use App\Controllers\PresetController;
use App\Controllers\ScheduleController;
use App\Controllers\SepayWebhookController;
use App\Controllers\SuperAdminBillingController;
use App\Controllers\SuperAdminController;
use App\Controllers\SuperAdminInboxController;
use App\Controllers\SuperAdminMigrationController;
use App\Controllers\SystemController;
use App\Controllers\TelegramAccountController;
use App\Controllers\TelegramGroupController;
use App\Controllers\WorkerController;
use App\Controllers\SavedMessageController;
use App\Controllers\QuickSendController;

$router = app()->router();

$router->get('/health', [SystemController::class, 'health']);
$router->get('/system/asset-version', [SystemController::class, 'assetVersion']);
$router->get('/cron/run', [SystemController::class, 'cron']);
$router->get('/cron/inbox-sync', [SystemController::class, 'inboxCron']);
$router->get('/system/migrate', [SystemController::class, 'migrate']);
$router->post('/webhooks/sepay', [SepayWebhookController::class, 'handle'], ['no_csrf']);

$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->get('/register', [AuthController::class, 'showRegister'], ['guest']);
$router->post('/register', [AuthController::class, 'register'], ['guest']);

$router->get('/', [DashboardController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/expired', [ExpiredAccessController::class, 'show'], ['auth']);
$router->get('/billing', [BillingController::class, 'index'], ['auth']);
$router->post('/billing/orders', [BillingController::class, 'createOrder'], ['auth']);
$router->get('/billing/orders/status', [BillingController::class, 'orderStatus'], ['auth']);
$router->post('/billing/orders/cancel', [BillingController::class, 'cancelOrder'], ['auth']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);
$router->post('/presets/starter-kit', [PresetController::class, 'installStarterKit'], ['auth', 'subscription_active']);

$router->get('/accounts', [TelegramAccountController::class, 'index'], ['auth', 'subscription_active']);
$router->post('/accounts', [TelegramAccountController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/accounts/qr/start', [TelegramAccountController::class, 'startQr'], ['auth', 'subscription_active']);
$router->post('/accounts/qr/poll', [TelegramAccountController::class, 'pollQr'], ['auth', 'subscription_active']);
$router->post('/accounts/qr/password', [TelegramAccountController::class, 'qrPassword'], ['auth', 'subscription_active']);
$router->post('/accounts/qr/cancel', [TelegramAccountController::class, 'cancelQr'], ['auth', 'subscription_active']);
$router->post('/accounts/update-name', [TelegramAccountController::class, 'updateName'], ['auth', 'subscription_active']);
$router->post('/accounts/delete', [TelegramAccountController::class, 'delete'], ['auth', 'subscription_active']);
$router->post('/accounts/toggle-active', [TelegramAccountController::class, 'toggleActive'], ['auth', 'subscription_active']);
$router->post('/accounts/send-code', [TelegramAccountController::class, 'sendCode'], ['auth', 'subscription_active']);
$router->post('/accounts/verify-code', [TelegramAccountController::class, 'verifyCode'], ['auth', 'subscription_active']);
$router->post('/accounts/verify-password', [TelegramAccountController::class, 'verifyPassword'], ['auth', 'subscription_active']);
$router->post('/accounts/safety-mode', [TelegramAccountController::class, 'changeSafetyMode'], ['auth', 'subscription_active']);

$router->get('/groups', [TelegramGroupController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/groups/dialogs', [TelegramGroupController::class, 'dialogs'], ['auth', 'subscription_active']);
$router->get('/groups/topics', [TelegramGroupController::class, 'topics'], ['auth', 'subscription_active']);
$router->post('/groups/import', [TelegramGroupController::class, 'import'], ['auth', 'subscription_active']);
$router->post('/groups/sync-permissions', [TelegramGroupController::class, 'syncPermissions'], ['auth', 'subscription_active']);
$router->post('/groups', [TelegramGroupController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/groups/update', [TelegramGroupController::class, 'update'], ['auth', 'subscription_active']);
$router->post('/groups/delete', [TelegramGroupController::class, 'delete'], ['auth', 'subscription_active']);

$router->get('/labels', [LabelController::class, 'index'], ['auth', 'subscription_active']);
$router->post('/labels', [LabelController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/labels/update', [LabelController::class, 'update'], ['auth', 'subscription_active']);
$router->post('/labels/delete', [LabelController::class, 'delete'], ['auth', 'subscription_active']);

$router->get('/templates', [MessageTemplateController::class, 'index'], ['auth', 'subscription_active']);
$router->post('/templates/preview', [MessageTemplateController::class, 'preview'], ['auth', 'subscription_active']);
$router->post('/templates', [MessageTemplateController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/templates/update', [MessageTemplateController::class, 'update'], ['auth', 'subscription_active']);
$router->post('/templates/clone', [MessageTemplateController::class, 'clone'], ['auth', 'subscription_active']);
$router->post('/templates/delete', [MessageTemplateController::class, 'delete'], ['auth', 'subscription_active']);
$router->post('/templates/forward', [MessageTemplateController::class, 'storeForward'], ['auth', 'subscription_active']);

$router->get('/accounts/saved-messages', [SavedMessageController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/quick-send/bootstrap', [QuickSendController::class, 'bootstrap'], ['auth', 'subscription_active']);
$router->post('/quick-send', [QuickSendController::class, 'store'], ['auth', 'subscription_active']);

$router->get('/custom-emojis', [CustomEmojiController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/custom-emojis/preview', [CustomEmojiController::class, 'preview'], ['auth', 'subscription_active']);
$router->get('/custom-emojis/telegram/packs', [CustomEmojiController::class, 'telegramPacks'], ['auth', 'subscription_active']);
$router->get('/custom-emojis/telegram/pack-items', [CustomEmojiController::class, 'telegramPackItems'], ['auth', 'subscription_active']);
$router->get('/custom-emojis/telegram/saved-scan', [CustomEmojiController::class, 'telegramSavedScan'], ['auth', 'subscription_active']);
$router->get('/custom-emojis/telegram/preview', [CustomEmojiController::class, 'telegramPreview'], ['auth', 'subscription_active']);
$router->post('/custom-emojis', [CustomEmojiController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/custom-emojis/import-bulk', [CustomEmojiController::class, 'bulkImport'], ['auth', 'subscription_active']);
$router->post('/custom-emojis/import-telegram', [CustomEmojiController::class, 'importFromTelegram'], ['auth', 'subscription_active']);
$router->post('/custom-emojis/update', [CustomEmojiController::class, 'update'], ['auth', 'subscription_active']);
$router->post('/custom-emojis/delete', [CustomEmojiController::class, 'delete'], ['auth', 'subscription_active']);

$router->get('/schedules', [ScheduleController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/schedules/preview', [ScheduleController::class, 'preview'], ['auth', 'subscription_active']);
$router->post('/schedules', [ScheduleController::class, 'store'], ['auth', 'subscription_active']);
$router->post('/schedules/send-now', [ScheduleController::class, 'sendNow'], ['auth', 'subscription_active']);
$router->post('/schedules/update', [ScheduleController::class, 'update'], ['auth', 'subscription_active']);
$router->post('/schedules/toggle', [ScheduleController::class, 'toggle'], ['auth', 'subscription_active']);
$router->post('/schedules/delete', [ScheduleController::class, 'delete'], ['auth', 'subscription_active']);

$router->get('/logs', [LogController::class, 'index'], ['auth', 'subscription_active']);
$router->get('/notifications', [NotificationController::class, 'index'], ['auth']);
$router->post('/notifications/read', [NotificationController::class, 'markRead'], ['auth']);
$router->post('/notifications/read-all', [NotificationController::class, 'markAllRead'], ['auth']);

$router->get('/admin/users', [SuperAdminController::class, 'users'], ['auth', 'super_admin']);
$router->get('/admin/users/details', [SuperAdminController::class, 'userDetails'], ['auth', 'super_admin']);
$router->post('/admin/users', [SuperAdminController::class, 'storeUser'], ['auth', 'super_admin']);
$router->post('/admin/users/status', [SuperAdminController::class, 'toggleUserStatus'], ['auth', 'super_admin']);
$router->post('/admin/users/limits', [SuperAdminController::class, 'updateLimits'], ['auth', 'super_admin']);
$router->get('/admin/subscriptions', [SuperAdminController::class, 'subscriptions'], ['auth', 'super_admin']);
$router->get('/admin/subscriptions/details', [SuperAdminController::class, 'subscriptionDetails'], ['auth', 'super_admin']);
$router->post('/admin/subscriptions/adjust', [SuperAdminController::class, 'adjustSubscription'], ['auth', 'super_admin']);
$router->get('/admin/plans', [SuperAdminBillingController::class, 'plans'], ['auth', 'super_admin']);
$router->post('/admin/plans', [SuperAdminBillingController::class, 'storePlan'], ['auth', 'super_admin']);
$router->post('/admin/plans/update', [SuperAdminBillingController::class, 'updatePlan'], ['auth', 'super_admin']);
$router->post('/admin/plans/toggle', [SuperAdminBillingController::class, 'togglePlan'], ['auth', 'super_admin']);
$router->get('/admin/payments', [SuperAdminBillingController::class, 'payments'], ['auth', 'super_admin']);
$router->post('/admin/payments/approve', [SuperAdminBillingController::class, 'approveOrderManually'], ['auth', 'super_admin']);
$router->get('/admin/settings', [SuperAdminController::class, 'settings'], ['auth', 'super_admin']);
$router->post('/admin/settings', [SuperAdminController::class, 'updateSettings'], ['auth', 'super_admin']);
$router->get('/admin/safety', [SuperAdminController::class, 'safety'], ['auth', 'super_admin']);
$router->post('/admin/safety/mode', [SuperAdminController::class, 'changeAccountSafetyMode'], ['auth', 'super_admin']);
$router->get('/admin/workers', [WorkerController::class, 'index'], ['auth', 'super_admin']);
$router->get('/admin/migrations', [SuperAdminMigrationController::class, 'index'], ['auth', 'super_admin']);
$router->post('/admin/migrations/run', [SuperAdminMigrationController::class, 'run'], ['auth', 'super_admin']);

$router->get('/admin/inbox', [SuperAdminInboxController::class, 'index'], ['auth', 'super_admin']);
$router->get('/admin/inbox/accounts', [SuperAdminInboxController::class, 'accounts'], ['auth', 'super_admin']);
$router->get('/admin/inbox/dialogs', [SuperAdminInboxController::class, 'dialogs'], ['auth', 'super_admin']);
$router->get('/admin/inbox/topics', [SuperAdminInboxController::class, 'topics'], ['auth', 'super_admin']);
$router->get('/admin/inbox/messages', [SuperAdminInboxController::class, 'messages'], ['auth', 'super_admin']);
$router->get('/admin/inbox/media', [SuperAdminInboxController::class, 'media'], ['auth', 'super_admin']);
$router->post('/admin/inbox/sync-account', [SuperAdminInboxController::class, 'syncAccount'], ['auth', 'super_admin']);
$router->post('/admin/inbox/sync-dialog', [SuperAdminInboxController::class, 'syncDialog'], ['auth', 'super_admin']);
$router->post('/admin/inbox/load-older', [SuperAdminInboxController::class, 'loadOlder'], ['auth', 'super_admin']);
