<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\CronExpression;
use App\Core\Session;
use App\Models\AccountSafetyPolicyEvent;
use App\Models\TelegramAccount;
use App\Services\AccountSafetyPolicyService;
use App\Services\TelegramService;
use DateTimeImmutable;
use DateTimeZone;

class TelegramAccountController extends Controller
{
    public function __construct(
        private readonly TelegramAccount $accounts = new TelegramAccount(),
        private readonly TelegramService $telegram = new TelegramService()
    ) {
    }

    public function index(Request $request): void
    {
        $userId = (int) auth()->id();
        $this->accounts->cleanupAbandonedQrLogins($userId);
        $result = $this->accounts->paginateForUser($userId, (int) $request->query('page', 1), pagination_per_page(20));
        $policy = new AccountSafetyPolicyService(app()->db(), new CronExpression());
        $policy->preloadUsage(array_column($result['items'], 'id'));
        $result['items'] = array_map(static function (array $account) use ($policy): array {
            $account['safety'] = $policy->statusForAccount($account);
            return $account;
        }, $result['items']);
        $user = auth()->user() ?? [];

        $this->render('accounts/index', [
            'title' => 'Telegram Accounts',
            'accounts' => $result['items'],
            'pagination' => $result['pagination'],
            'canOverrideSafety' => (string) ($user['role'] ?? '') === 'super_admin'
                || ((bool) ($user['can_override_safety_limits'] ?? false) && $policy->adminSelfOverrideEnabled()),
            'safetyEvents' => (new AccountSafetyPolicyEvent())->recentForUser((int) auth()->id(), 20),
        ]);
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->input('name'));
        $countryCode = trim((string) $request->input('country_code'));
        $phone = trim((string) $request->input('phone_number'));
        $user = auth()->user() ?? [];

        if ($name === '' || $countryCode === '' || $phone === '') {
            $this->redirectWith('/accounts', error: 'Tên account, mã quốc gia và số điện thoại là bắt buộc.');
        }

        $phone = preg_replace('/\s+/', '', $phone) ?? '';
        $phone = preg_replace('/^0/', '', $phone) ?? '';
        $allowedCountryCodes = [
            '+1', '+7', '+33', '+44', '+49', '+56', '+60', '+61', '+62', '+63', '+64', '+65', '+66',
            '+81', '+82', '+84', '+86', '+91', '+95', '+852', '+853', '+855', '+856', '+886', '+971',
        ];

        if (!in_array($countryCode, $allowedCountryCodes, true)) {
            $this->redirectWith('/accounts', error: 'Mã quốc gia không hợp lệ.');
        }

        if (preg_match('/^[1-9]\d+$/', $phone) !== 1) {
            $this->redirectWith(
                '/accounts',
                error: 'Phần số điện thoại chỉ được chứa chữ số. Ví dụ: chọn +84 rồi nhập 0987654321 hoặc 987654321.',
            );
        }

        $phone = $countryCode . $phone;

        if (preg_match('/^\+[1-9]\d{7,14}$/', $phone) !== 1) {
            $this->redirectWith('/accounts', error: 'Số điện thoại không đúng độ dài quốc tế.');
        }

        $userId = (int) auth()->id();
        $limit = auth()->access()->accountLimit($user);

        try {
            $result = app()->db()->transaction(function () use ($userId, $phone, $name, $limit): string {
                $existing = $this->accounts->findByPhoneForUserIncludingDeleted($userId, $phone, true);

                if ($existing !== null && (int) ($existing['is_deleted'] ?? 0) === 0) {
                    return 'exists';
                }

                if (auth()->access()->limitReached($limit, $this->accounts->visibleCountForUser($userId))) {
                    return 'limit';
                }

                $now = gmdate('Y-m-d H:i:s');
                if ($existing !== null) {
                    $this->accounts->updateById((int) $existing['id'], [
                        'name' => $name,
                        'is_deleted' => 0,
                        'updated_at' => $now,
                    ]);
                    $this->prepareSchedulesAfterRestore((int) $existing['id'], $now);
                    return 'restored';
                }

                $this->accounts->create([
                    'user_id' => $userId,
                    'name' => $name,
                    'phone_number' => $phone,
                    'login_method' => 'otp',
                    'qr_expires_at' => null,
                    'session_name' => 'account_' . $userId . '_' . bin2hex(random_bytes(16)),
                    'session_status' => 'draft',
                    'is_active' => 1,
                    'is_deleted' => 0,
                    'meta_json' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return 'created';
            });
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $this->redirectWith('/accounts', error: 'Số điện thoại này đã được thêm vào workspace.');
            }
            throw $exception;
        }

        if ($result === 'exists') {
            $this->redirectWith('/accounts', error: 'Số điện thoại này đã được thêm vào workspace.');
        }
        if ($result === 'limit') {
            $this->redirectWith(
                '/accounts',
                error: 'Tài khoản của bạn chỉ có thể quản lý tối đa ' . auth()->access()->limitLabel($limit) . ' tài khoản Telegram. Để thêm nhiều hơn, vui lòng liên hệ quản trị viên để nâng cấp.',
            );
        }
        if ($result === 'restored') {
            $this->redirectWith('/accounts', success: 'Đã thêm tài khoản Telegram.');
        }

        $this->redirectWith('/accounts', success: 'Đã tạo account Telegram, tiếp theo hãy gửi mã đăng nhập.');
    }

    public function startQr(Request $request): void
    {
        header('Cache-Control: no-store');
        $user = auth()->user() ?? [];
        $userId = (int) auth()->id();
        $limit = auth()->access()->accountLimit($user);
        if (auth()->access()->limitReached($limit, $this->accounts->visibleCountForUser($userId))) {
            $this->jsonError(
                'Tài khoản của bạn chỉ có thể quản lý tối đa ' . auth()->access()->limitLabel($limit) . ' tài khoản Telegram. Để thêm nhiều hơn, vui lòng liên hệ quản trị viên để nâng cấp.'
            );
        }

        $now = gmdate('Y-m-d H:i:s');
        app()->db()->update('telegram_accounts', [
            'session_status' => 'cancelled',
            'is_deleted' => 1,
            'qr_expires_at' => null,
            'updated_at' => $now,
        ], 'user_id = :user_id AND login_method = :login_method AND session_status IN (\'qr_pending\', \'password_required\')', [
            'user_id' => $userId,
            'login_method' => 'qr',
        ]);
        $accountId = $this->accounts->create([
            'user_id' => $userId,
            'name' => 'Đang kết nối Telegram',
            'phone_number' => null,
            'login_method' => 'qr',
            'qr_expires_at' => null,
            'session_name' => 'account_' . $userId . '_' . bin2hex(random_bytes(16)),
            'session_status' => 'qr_pending',
            'is_active' => 1,
            'is_deleted' => 1,
            'meta_json' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $account = app()->db()->fetch(
            'SELECT * FROM telegram_accounts WHERE id = :id AND user_id = :user_id LIMIT 1',
            ['id' => $accountId, 'user_id' => $userId]
        );

        Session::close();

        try {
            $result = $this->telegram->startQrLogin($account ?? []);
            if (($result['status'] ?? '') === 'active') {
                $persisted = $this->persistConnectedProfile($account ?? [], $result);
                if ($persisted['outcome'] === 'duplicate') {
                    $this->jsonError('Tài khoản Telegram này đã được thêm trước đó trong workspace.', 409, ['state' => 'duplicate']);
                }
                $result['account_id'] = $persisted['account_id'];
            } else {
                $this->saveQrResult($accountId, $result);
            }
            $this->jsonSuccess($result['message'], $this->qrPayload($accountId, $result));
        } catch (\Throwable $exception) {
            $this->accounts->updateById($accountId, [
                'is_deleted' => 1,
                'session_status' => 'cancelled',
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function pollQr(Request $request): void
    {
        header('Cache-Control: no-store');
        $account = $this->ownedQrAccount((int) $request->input('account_id'));
        if ((string) ($account['login_method'] ?? '') !== 'qr') {
            $this->jsonError('Tài khoản này không sử dụng đăng nhập bằng QR.');
        }

        $lockName = 'tele_sender_qr_' . (int) $account['id'];
        $lock = app()->db()->fetch('SELECT GET_LOCK(:lock_name, 1) AS acquired', ['lock_name' => $lockName]);
        if ((int) ($lock['acquired'] ?? 0) !== 1) {
            $this->jsonSuccess('Đang kiểm tra trạng thái đăng nhập.', [
                'account_id' => (int) $account['id'],
                'state' => 'qr_pending',
                'qr_image' => null,
                'expires_at' => !empty($account['qr_expires_at'])
                    ? str_replace(' ', 'T', (string) $account['qr_expires_at']) . 'Z'
                    : null,
                'hint' => null,
            ]);
        }

        Session::close();

        try {
            $result = $this->telegram->pollQrLogin($account);
        } catch (\Throwable $exception) {
            app()->db()->fetch('SELECT RELEASE_LOCK(:lock_name) AS released', ['lock_name' => $lockName]);
            $this->jsonError($exception->getMessage(), 422);
        }
        app()->db()->fetch('SELECT RELEASE_LOCK(:lock_name) AS released', ['lock_name' => $lockName]);

        try {
            if (($result['status'] ?? '') === 'active') {
                $persisted = $this->persistConnectedProfile($account, $result);
                if ($persisted['outcome'] === 'duplicate') {
                    $this->jsonError('Tài khoản Telegram này đã được thêm trước đó trong workspace.', 409, ['state' => 'duplicate']);
                }
                $result['account_id'] = $persisted['account_id'];
            } else {
                $this->saveQrResult((int) $account['id'], $result);
            }
            $this->jsonSuccess($result['message'], $this->qrPayload((int) $account['id'], $result));
        } catch (\Throwable $exception) {
            $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function qrPassword(Request $request): void
    {
        header('Cache-Control: no-store');
        $account = $this->ownedQrAccount((int) $request->input('account_id'));
        $password = (string) $request->input('password');
        if ($password === '') {
            $this->jsonError('Bạn cần nhập mật khẩu 2FA.');
        }

        Session::close();

        try {
            $result = $this->telegram->completeQrPassword($account, $password);
            $persisted = $this->persistConnectedProfile($account, $result);
            if ($persisted['outcome'] === 'duplicate') {
                $this->jsonError('Tài khoản Telegram này đã được thêm trước đó trong workspace.', 409, ['state' => 'duplicate']);
            }
            $result['account_id'] = $persisted['account_id'];
            $this->jsonSuccess($result['message'], $this->qrPayload((int) $account['id'], $result));
        } catch (\Throwable $exception) {
            $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function cancelQr(Request $request): void
    {
        header('Cache-Control: no-store');
        $account = $this->ownedQrAccount((int) $request->input('account_id'));
        if ((string) ($account['login_method'] ?? '') !== 'qr') {
            $this->jsonError('Tài khoản này không sử dụng đăng nhập bằng QR.');
        }

        app()->db()->update('telegram_accounts', [
            'is_deleted' => 1,
            'session_status' => 'cancelled',
            'qr_expires_at' => null,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], 'id = :id AND user_id = :user_id AND login_method = :login_method AND session_status <> :active', [
            'id' => (int) $account['id'],
            'user_id' => (int) auth()->id(),
            'login_method' => 'qr',
            'active' => 'active',
        ]);
        $this->jsonSuccess('Đã hủy thao tác thêm tài khoản.');
    }

    public function updateName(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));
        $name = trim((string) $request->input('name'));
        if ($name === '') {
            $this->redirectWith('/accounts', error: 'Tên hiển thị là bắt buộc.');
        }
        if (mb_strlen($name) > 120) {
            $this->redirectWith('/accounts', error: 'Tên hiển thị không được dài quá 120 ký tự.');
        }

        $this->accounts->updateById((int) $account['id'], [
            'name' => $name,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->redirectWith('/accounts', success: 'Đã cập nhật tên tài khoản.');
    }

    public function delete(Request $request): void
    {
        $accountId = (int) $request->input('account_id');
        $userId = (int) auth()->id();

        $result = app()->db()->transaction(function () use ($accountId, $userId): string {
            $account = app()->db()->fetch(
                'SELECT *
                 FROM telegram_accounts
                 WHERE id = :id AND user_id = :user_id AND is_deleted = 0
                 LIMIT 1 FOR UPDATE',
                ['id' => $accountId, 'user_id' => $userId]
            );

            if ($account === null) {
                return 'missing';
            }

            $lockedUntil = (string) ($account['dispatch_locked_until'] ?? '');
            if ($lockedUntil !== '' && $lockedUntil >= gmdate('Y-m-d H:i:s')) {
                return 'busy';
            }

            app()->db()->update('telegram_accounts', [
                'is_deleted' => 1,
                'dispatch_locked_until' => null,
                'operation_lock_type' => null,
                'operation_lock_token' => null,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ], 'id = :id AND user_id = :user_id AND is_deleted = 0', [
                'id' => $accountId,
                'user_id' => $userId,
            ]);

            return 'deleted';
        });

        if ($result === 'missing') {
            abort404();
        }
        if ($result === 'busy') {
            $this->redirectWith('/accounts', error: 'Tài khoản đang thực hiện một tác vụ. Hãy thử xoá lại sau ít phút.');
        }

        $this->redirectWith(
            '/accounts',
            success: 'Đã xóa tài khoản Telegram.'
        );
    }

    public function sendCode(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));

        try {
            $result = $this->telegram->startLogin($account);
            $this->accounts->updateById((int) $account['id'], [
                'session_status' => $result['status'],
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->redirectWith('/accounts', success: $result['message']);
        } catch (\Throwable $exception) {
            $this->redirectWith('/accounts', error: $exception->getMessage());
        }
    }

    public function verifyCode(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));
        $code = trim((string) $request->input('code'));

        if ($code === '') {
            $this->redirectWith('/accounts', error: 'Bạn cần nhập mã OTP.');
        }

        try {
            $result = $this->telegram->completeCode($account, $code);
            $profile = $result['profile'] ?? [];

            $this->accounts->updateById((int) $account['id'], [
                'session_status' => $result['status'],
                'tg_user_id' => $profile['id'] ?? $account['tg_user_id'] ?? null,
                'tg_username' => $profile['username'] ?? $account['tg_username'] ?? null,
                'last_connected_at' => $result['status'] === 'active'
                    ? gmdate('Y-m-d H:i:s')
                    : ($account['last_connected_at'] ?? null),
                'meta_json' => $profile
                    ? json_encode($profile, JSON_UNESCAPED_UNICODE)
                    : ($account['meta_json'] ?? null),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->redirectWith('/accounts', success: $result['message']);
        } catch (\Throwable $exception) {
            $this->redirectWith('/accounts', error: $exception->getMessage());
        }
    }

    public function verifyPassword(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));
        $password = (string) $request->input('password');

        if ($password === '') {
            $this->redirectWith('/accounts', error: 'Bạn cần nhập mật khẩu 2FA.');
        }

        try {
            $result = $this->telegram->completePassword($account, $password);
            $profile = $result['profile'] ?? [];

            $this->accounts->updateById((int) $account['id'], [
                'session_status' => $result['status'],
                'tg_user_id' => $profile['id'] ?? null,
                'tg_username' => $profile['username'] ?? null,
                'last_connected_at' => gmdate('Y-m-d H:i:s'),
                'meta_json' => $profile ? json_encode($profile, JSON_UNESCAPED_UNICODE) : null,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->redirectWith('/accounts', success: $result['message']);
        } catch (\Throwable $exception) {
            $this->redirectWith('/accounts', error: $exception->getMessage());
        }
    }

    public function toggleActive(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));
        $isActive = (int) ($account['is_active'] ?? 1) === 1;

        $this->accounts->updateById((int) $account['id'], [
            'is_active' => $isActive ? 0 : 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->redirectWith(
            '/accounts',
            success: $isActive
                ? 'Đã tạm dừng tài khoản này.'
                : 'Đã bật lại tài khoản này.'
        );
    }

    public function changeSafetyMode(Request $request): void
    {
        $account = $this->ownedAccount((int) $request->input('account_id'));
        $actor = auth()->user() ?? [];

        try {
            $result = (new AccountSafetyPolicyService(app()->db(), new CronExpression()))->changeMode(
                $account,
                $actor,
                trim((string) $request->input('safety_mode')),
                trim((string) $request->input('queue_action', 'recalculate_from_now')),
                in_array((string) $request->input('acknowledged', '0'), ['1', 'true', 'on'], true),
                trim((string) $request->input('reason'))
            );
        } catch (\Throwable $exception) {
            $this->redirectWith('/accounts', error: $exception->getMessage());
        }

        $queueMessage = $result['queue_blocked_reason'] !== null
            ? ' Hàng đợi chưa được giải phóng vì: ' . $result['queue_blocked_reason']
            : ' Đã cập nhật ' . $result['queue_updated_count'] . ' lịch trong hàng đợi.';
        $this->redirectWith(
            '/accounts',
            success: 'Đã chuyển account sang chế độ ' . $result['mode_label'] . '.' . $queueMessage
        );
    }

    private function ownedAccount(int $accountId): array
    {
        $account = $this->accounts->findForUser($accountId, (int) auth()->id());

        if ($account === null) {
            abort404();
        }

        return $account;
    }

    private function ownedQrAccount(int $accountId): array
    {
        $account = app()->db()->fetch(
            'SELECT * FROM telegram_accounts
             WHERE id = :id AND user_id = :user_id AND login_method = :login_method
               AND session_status IN (\'qr_pending\', \'password_required\')
             LIMIT 1',
            [
                'id' => $accountId,
                'user_id' => (int) auth()->id(),
                'login_method' => 'qr',
            ]
        );
        if ($account === null) {
            abort404();
        }

        return $account;
    }

    private function saveQrResult(int $accountId, array $result): void
    {
        $expiresAt = isset($result['expires_at']) && is_string($result['expires_at'])
            ? gmdate('Y-m-d H:i:s', strtotime($result['expires_at']))
            : null;
        $this->accounts->updateById($accountId, [
            'session_status' => (string) ($result['status'] ?? 'qr_pending'),
            'qr_expires_at' => $expiresAt,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function qrPayload(int $accountId, array $result): array
    {
        return [
            'account_id' => (int) ($result['account_id'] ?? $accountId),
            'state' => (string) ($result['status'] ?? 'qr_pending'),
            'qr_image' => $result['qr_image'] ?? null,
            'expires_at' => $result['expires_at'] ?? null,
            'hint' => $result['hint'] ?? null,
        ];
    }

    private function persistConnectedProfile(array $account, array $result): array
    {
        $profile = (array) ($result['profile'] ?? []);
        $telegramUserId = $profile['id'] ?? null;
        if ($telegramUserId === null) {
            throw new \RuntimeException('Telegram chưa trả về thông tin tài khoản. Vui lòng thử lại.');
        }

        $phone = trim((string) ($profile['phone'] ?? ''));
        $phone = $phone !== '' ? '+' . ltrim($phone, '+') : null;
        $profileName = $this->telegramProfileName($profile, $phone);
        $now = gmdate('Y-m-d H:i:s');

        return app()->db()->transaction(function () use ($account, $telegramUserId, $profile, $phone, $profileName, $now): array {
            $pending = app()->db()->fetch(
                'SELECT * FROM telegram_accounts WHERE id = :id AND user_id = :user_id LIMIT 1 FOR UPDATE',
                ['id' => (int) $account['id'], 'user_id' => (int) $account['user_id']]
            );
            if ($pending === null || !in_array((string) ($pending['session_status'] ?? ''), ['qr_pending', 'password_required'], true)) {
                throw new \RuntimeException('Thao tác thêm tài khoản đã được hủy.');
            }

            $existing = app()->db()->fetch(
                'SELECT * FROM telegram_accounts
                 WHERE user_id = :user_id AND id <> :id
                   AND (tg_user_id = :tg_user_id OR (:phone_is_set = 1 AND phone_number = :phone_number))
                 ORDER BY is_deleted ASC, id DESC LIMIT 1 FOR UPDATE',
                [
                    'user_id' => (int) $account['user_id'],
                    'tg_user_id' => (string) $telegramUserId,
                    'phone_is_set' => $phone !== null ? 1 : 0,
                    'phone_number' => $phone,
                    'id' => (int) $account['id'],
                ]
            );

            if ($existing !== null && (int) ($existing['is_deleted'] ?? 0) === 0) {
                $this->accounts->updateById((int) $account['id'], [
                    'is_deleted' => 1,
                    'session_status' => 'duplicate',
                    'updated_at' => $now,
                ]);
                return ['outcome' => 'duplicate', 'account_id' => (int) $existing['id']];
            }

            $updates = [
                'name' => $profileName,
                'session_status' => 'active',
                'phone_number' => $phone,
                'login_method' => 'qr',
                'tg_user_id' => $telegramUserId,
                'tg_username' => $profile['username'] ?? null,
                'last_connected_at' => $now,
                'qr_expires_at' => null,
                'meta_json' => json_encode($profile, JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
                'is_deleted' => 0,
                'updated_at' => $now,
            ];

            if ($existing !== null) {
                $pendingSession = (string) $pending['session_name'];
                $oldSession = (string) $existing['session_name'];
                $temporarySession = 'qr_merged_' . (int) $account['id'] . '_' . bin2hex(random_bytes(8));
                $this->accounts->updateById((int) $account['id'], [
                    'session_name' => $temporarySession,
                    'is_deleted' => 1,
                    'session_status' => 'merged',
                    'updated_at' => $now,
                ]);
                $updates['session_name'] = $pendingSession;
                $this->accounts->updateById((int) $existing['id'], $updates);
                $this->accounts->updateById((int) $account['id'], ['session_name' => $oldSession]);
                $this->prepareSchedulesAfterRestore((int) $existing['id'], $now);
                return ['outcome' => 'restored', 'account_id' => (int) $existing['id']];
            }

            $this->accounts->updateById((int) $account['id'], $updates);
            return ['outcome' => 'active', 'account_id' => (int) $account['id']];
        });
    }

    private function telegramProfileName(array $profile, ?string $phone): string
    {
        $name = trim(implode(' ', array_filter([
            trim((string) ($profile['first_name'] ?? '')),
            trim((string) ($profile['last_name'] ?? '')),
        ], static fn (string $part): bool => $part !== '')));
        if ($name !== '') {
            return mb_substr($name, 0, 120);
        }

        $username = trim((string) ($profile['username'] ?? ''));
        if ($username !== '') {
            return mb_substr('@' . ltrim($username, '@'), 0, 120);
        }

        return $phone ?? 'Tài khoản Telegram';
    }

    private function prepareSchedulesAfterRestore(int $accountId, string $now): void
    {
        $jobs = app()->db()->fetchAll(
            'SELECT id, cron_expression, timezone, delivery_mode, schedule_type, next_run_at
             FROM schedule_jobs
             WHERE telegram_account_id = :account_id AND status = :status
             FOR UPDATE',
            ['account_id' => $accountId, 'status' => 'active']
        );
        $nowUtc = new DateTimeImmutable($now, new DateTimeZone('UTC'));
        $cron = new CronExpression();

        foreach ($jobs as $job) {
            $isOneTime = (string) ($job['delivery_mode'] ?? '') === 'once'
                || (string) ($job['schedule_type'] ?? '') === 'one_time';
            $nextRunAt = trim((string) ($job['next_run_at'] ?? ''));

            if ($isOneTime) {
                $updates = [
                    'occurrence_due_at' => null,
                    'dispatch_locked_until' => null,
                    'queue_reason_code' => null,
                    'updated_at' => $now,
                ];
                if ($nextRunAt === '' || $nextRunAt <= $now) {
                    $updates['status'] = 'paused';
                    $updates['last_error'] = 'Lịch một lần đã quá hạn. Hãy chọn thời gian mới rồi bật lại lịch.';
                }
                app()->db()->update('schedule_jobs', $updates, 'id = :id', ['id' => (int) $job['id']]);
                continue;
            }

            try {
                $next = $cron->nextRun(
                    (string) $job['cron_expression'],
                    $nowUtc,
                    (string) $job['timezone']
                )->setTimezone(new DateTimeZone('UTC'));
                app()->db()->update('schedule_jobs', [
                    'next_run_at' => $next->format('Y-m-d H:i:s'),
                    'occurrence_due_at' => null,
                    'last_error' => null,
                    'queue_reason_code' => null,
                    'dispatch_locked_until' => null,
                    'updated_at' => $now,
                ], 'id = :id', ['id' => (int) $job['id']]);
            } catch (\Throwable) {
                app()->db()->update('schedule_jobs', [
                    'status' => 'paused',
                    'last_error' => 'Lịch đã được tạm dừng vì cấu hình thời gian không còn hợp lệ.',
                    'occurrence_due_at' => null,
                    'queue_reason_code' => null,
                    'dispatch_locked_until' => null,
                    'updated_at' => $now,
                ], 'id = :id', ['id' => (int) $job['id']]);
            }
        }
    }
}
