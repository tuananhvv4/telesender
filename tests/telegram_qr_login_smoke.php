<?php

declare(strict_types=1);

use App\Controllers\TelegramAccountController;
use App\Core\Application;
use App\Models\TelegramAccount;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$app = Application::boot(base_path());
$db = $app->db();
$suffix = bin2hex(random_bytes(5));
$userId = null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $now = gmdate('Y-m-d H:i:s');
    $userId = $db->insert('users', [
        'name' => 'QR login smoke test',
        'email' => 'qr-login-' . $suffix . '@example.test',
        'password_hash' => password_hash($suffix, PASSWORD_DEFAULT),
        'role' => 'admin',
        'status' => 'active',
        'subscription_expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
        'max_telegram_accounts' => null,
        'max_schedule_jobs' => null,
        'can_override_safety_limits' => 0,
        'internal_note' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $oldSession = 'qr_old_' . $suffix;
    $newSession = 'qr_new_' . $suffix;
    $telegramUserId = random_int(10000000, 99999999);
    $oldId = $db->insert('telegram_accounts', [
        'user_id' => $userId,
        'name' => 'Old QR account',
        'phone_number' => '+8491' . random_int(1000000, 9999999),
        'login_method' => 'otp',
        'session_name' => $oldSession,
        'session_status' => 'active',
        'is_active' => 1,
        'is_deleted' => 1,
        'tg_user_id' => $telegramUserId,
        'meta_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $pendingId = $db->insert('telegram_accounts', [
        'user_id' => $userId,
        'name' => 'Restored by QR',
        'phone_number' => null,
        'login_method' => 'qr',
        'qr_expires_at' => gmdate('Y-m-d H:i:s', time() + 60),
        'session_name' => $newSession,
        'session_status' => 'qr_pending',
        'is_active' => 1,
        'is_deleted' => 1,
        'meta_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $accounts = new TelegramAccount();
    $controller = new TelegramAccountController($accounts);
    $method = new ReflectionMethod($controller, 'persistConnectedProfile');
    $pendingAccount = $db->fetch('SELECT * FROM telegram_accounts WHERE id = :id', ['id' => $pendingId]);
    $outcome = $method->invoke($controller, $pendingAccount, [
        'status' => 'active',
        'profile' => [
            'id' => $telegramUserId,
            'phone' => '84901234567',
            'first_name' => 'Telegram',
            'last_name' => 'User',
            'username' => 'qr_smoke_' . $suffix,
        ],
    ]);

    $restored = $db->fetch('SELECT * FROM telegram_accounts WHERE id = :id', ['id' => $oldId]);
    $pending = $db->fetch('SELECT * FROM telegram_accounts WHERE id = :id', ['id' => $pendingId]);
    $assert(($outcome['outcome'] ?? '') === 'restored', 'QR login must restore an existing deleted Telegram identity.');
    $assert((int) ($outcome['account_id'] ?? 0) === $oldId, 'Restoration must keep the original account id.');
    $assert((int) ($restored['is_deleted'] ?? 1) === 0, 'Restored account must become visible.');
    $assert((string) ($restored['session_name'] ?? '') === $newSession, 'Restored account must use the newly authenticated session.');
    $assert((string) ($restored['phone_number'] ?? '') === '+84901234567', 'QR profile phone must be persisted.');
    $assert((string) ($restored['name'] ?? '') === 'Telegram User', 'QR login must use the Telegram profile name.');
    $assert((int) ($pending['is_deleted'] ?? 0) === 1, 'Temporary QR account must be hidden after restoration.');
    $assert((string) ($pending['session_name'] ?? '') === $oldSession, 'The old session name must move to the hidden temporary row.');

    echo "Telegram QR login smoke test passed.\n";
} finally {
    if ($userId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $userId]);
    }
}
