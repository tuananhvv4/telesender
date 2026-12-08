<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Session;

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $base = dirname(__DIR__);
        return $path === '' ? $base : $base . DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR);
    }
}

if (!function_exists('public_path')) {
    function public_path(string $path = ''): string
    {
        return base_path('public' . ($path ? DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : ''));
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path ? DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : ''));
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key) ?: $default;
    }
}

if (!function_exists('app')) {
    function app(): Application
    {
        return Application::instance();
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return app()->config($key, $default);
    }
}

if (!function_exists('request')) {
    function request(): App\Core\Request
    {
        return app()->request();
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) config('app.url', ''), '/');
        $path = ltrim($path, '/');
        return $path === '' ? $base : $base . '/' . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $normalizedPath = ltrim($path, '/');
        $assetUrl = url('assets/' . $normalizedPath);
        $forcedVersion = trim((string) env('APP_ASSET_VERSION', ''));
        static $versionCache = [];

        if (!array_key_exists($normalizedPath, $versionCache)) {
            $fullPath = public_path('assets/' . $normalizedPath);

            if (is_file($fullPath)) {
                $mtime = filemtime($fullPath);
                $size = filesize($fullPath);
                $versionCache[$normalizedPath] = substr(
                    sha1(($mtime !== false ? (string) $mtime : '0') . ':' . ($size !== false ? (string) $size : '0')),
                    0,
                    10
                );
            } else {
                $versionCache[$normalizedPath] = null;
            }
        }

        $version = $versionCache[$normalizedPath];

        if ($forcedVersion !== '') {
            $version = $version === null || $version === ''
                ? $forcedVersion
                : $forcedVersion . '-' . $version;
        }

        if ($version === null || $version === '') {
            return $assetUrl;
        }

        return $assetUrl . '?v=' . rawurlencode((string) $version);
    }
}

if (!function_exists('app_asset_version')) {
    /**
     * Return one fingerprint for all files that can be served as application assets.
     * The fingerprint changes when a bundle, stylesheet, font, or icon is deployed.
     */
    function app_asset_version(): string
    {
        static $cachedVersions = [];
        $forcedVersion = trim((string) env('APP_ASSET_VERSION', ''));

        if (isset($cachedVersions[$forcedVersion])) {
            return $cachedVersions[$forcedVersion];
        }

        $hasher = hash_init('sha256');
        $assetRoot = public_path('assets');
        $files = [];

        if (is_dir($assetRoot)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($assetRoot, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }

                $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($assetRoot) + 1));
                $files[$relativePath] = $file->getMTime() . ':' . $file->getSize();
            }
        }

        ksort($files);

        foreach ($files as $relativePath => $fingerprint) {
            hash_update($hasher, $relativePath . "\0");
            hash_update($hasher, $fingerprint . "\0");
        }

        if ($forcedVersion !== '') {
            hash_update($hasher, "forced\0" . $forcedVersion);
        }

        return $cachedVersions[$forcedVersion] = hash_final($hasher);
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return Session::old($key, $default);
    }
}

if (!function_exists('flash')) {
    function flash(string $key): mixed
    {
        return Session::flash($key);
    }
}

if (!function_exists('auth')) {
    function auth(): App\Core\Auth
    {
        return app()->auth();
    }
}

if (!function_exists('user_is_super_admin')) {
    function user_is_super_admin(?array $user = null): bool
    {
        $user ??= auth()->user();

        if ($user === null) {
            return false;
        }

        return auth()->access()->isSuperAdmin($user);
    }
}

if (!function_exists('can_view_technical_errors')) {
    function can_view_technical_errors(): bool
    {
        try {
            return user_is_super_admin();
        } catch (Throwable) {
            return false;
        }
    }
}

if (!function_exists('user_is_expired')) {
    function user_is_expired(?array $user = null): bool
    {
        $user ??= auth()->user();

        if ($user === null) {
            return false;
        }

        return auth()->access()->isExpired($user);
    }
}

if (!function_exists('user_days_remaining')) {
    function user_days_remaining(?array $user = null): ?int
    {
        $user ??= auth()->user();

        if ($user === null) {
            return null;
        }

        return auth()->access()->daysRemaining($user);
    }
}

if (!function_exists('user_subscription_label')) {
    function user_subscription_label(?array $user = null): string
    {
        $user ??= auth()->user();

        if ($user === null) {
            return '';
        }

        return auth()->access()->subscriptionStateLabel($user);
    }
}

if (!function_exists('system_settings_map')) {
    function system_settings_map(): array
    {
        static $cache = null;

        if (is_array($cache)) {
            return $cache;
        }

        $model = new App\Models\SystemSetting();

        try {
            $cache = $model->resolvedMap();
        } catch (Throwable) {
            $cache = $model->defaults();
        }

        return $cache;
    }
}

if (!function_exists('support_contact_href')) {
    function support_contact_href(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return 'mailto:' . $value;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
            return in_array($scheme, ['http', 'https'], true) ? $value : null;
        }

        if (preg_match('/^\+?[0-9][0-9\s\-\(\)]*$/', $value) === 1) {
            return 'tel:' . preg_replace('/[^0-9+]/', '', $value);
        }

        return null;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Session::csrfToken();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('is_active_path')) {
    function is_active_path(string $path): bool
    {
        return trim(request()->path(), '/') === trim($path, '/');
    }
}

if (!function_exists('abort404')) {
    function abort404(string $message = 'Không tìm thấy tài nguyên yêu cầu.'): never
    {
        throw new App\Core\HttpException(404, $message);
    }
}

if (!function_exists('fmt_datetime')) {
    function fmt_datetime(?string $value, string $timezone = 'Asia/Ho_Chi_Minh'): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $date->setTimezone(new DateTimeZone($timezone))->format('d/m/Y H:i');
    }
}

if (!function_exists('safety_mode_label')) {
    function safety_mode_label(?string $mode): string
    {
        return match ((string) $mode) {
            'safe' => 'An toàn',
            'elevated' => 'Mở rộng giới hạn',
            'risk_accepted' => 'Chấp nhận rủi ro',
            default => '-',
        };
    }
}

if (!function_exists('dispatch_error_message')) {
    function dispatch_error_message(?string $message, ?bool $allowTechnical = null): string
    {
        $message = trim((string) $message);

        if ($message === '') {
            return '';
        }

        $allowTechnical ??= can_view_technical_errors();

        $normalized = strtoupper($message);
        $waitLabel = static function (int $seconds): string {
            $minutes = intdiv($seconds, 60);
            $remainingSeconds = $seconds % 60;

            if ($minutes > 0 && $remainingSeconds > 0) {
                return $minutes . ' phút ' . $remainingSeconds . ' giây';
            }

            return $minutes > 0 ? $minutes . ' phút' : $remainingSeconds . ' giây';
        };

        if (preg_match('/SLOWMODE_WAIT_([0-9]+)/i', $message, $matches) === 1) {
            return 'Nhóm đang bật chế độ gửi chậm. Có thể gửi lại sau ' . $waitLabel((int) $matches[1]) . '.';
        }

        if (preg_match('/FLOOD_WAIT_([0-9]+)/i', $message, $matches) === 1) {
            return 'Telegram đang tạm giới hạn tần suất gửi của tài khoản. Có thể thử lại sau ' . $waitLabel((int) $matches[1]) . '.';
        }

        $knownErrors = [
            'PEER_FLOOD' => 'Telegram đang hạn chế tài khoản do gửi quá nhiều tin. Hãy tạm dừng và thử lại sau.',
            'CHAT_WRITE_FORBIDDEN' => 'Tài khoản không có quyền gửi tin vào nhóm này.',
            'USER_BANNED_IN_CHANNEL' => 'Tài khoản đã bị cấm gửi tin trong nhóm này.',
            'CHANNEL_PRIVATE' => 'Tài khoản không còn quyền truy cập nhóm hoặc đã rời khỏi nhóm.',
            'CHAT_ADMIN_REQUIRED' => 'Thao tác này yêu cầu tài khoản có quyền quản trị trong nhóm.',
            'TOPIC_CLOSED' => 'Topic đích đã bị đóng. Hãy chọn topic khác hoặc mở lại topic trên Telegram.',
            'TOPIC_DELETED' => 'Topic đích đã bị xóa. Hãy cập nhật lại nhóm và chọn topic khác.',
            'CHANNEL_FORUM_MISSING' => 'Nhóm này không bật Topics. Hãy gửi vào nhóm chung thay vì chọn topic.',
            'MESSAGE_TOO_LONG' => 'Nội dung tin nhắn vượt quá giới hạn cho phép của Telegram.',
            'MESSAGE_EMPTY' => 'Nội dung tin nhắn đang trống hoặc không có nội dung hợp lệ để gửi.',
            'PEER_ID_INVALID' => 'Không xác định được nhóm Telegram. Hãy tải lại danh sách nhóm và chọn lại.',
            'CHANNEL_INVALID' => 'Nhóm Telegram không hợp lệ hoặc không còn tồn tại.',
            'CHAT_ID_INVALID' => 'ID nhóm Telegram không hợp lệ. Hãy cập nhật lại cấu hình nhóm.',
            'AUTH_KEY_UNREGISTERED' => 'Phiên đăng nhập Telegram đã hết hiệu lực. Hãy đăng nhập lại tài khoản.',
            'SESSION_REVOKED' => 'Phiên đăng nhập Telegram đã bị thu hồi. Hãy đăng nhập lại tài khoản.',
            'PHONE_NUMBER_BANNED' => 'Số điện thoại của tài khoản đã bị Telegram khóa.',
        ];

        foreach ($knownErrors as $code => $friendlyMessage) {
            if (str_contains($normalized, $code)) {
                return $friendlyMessage;
            }
        }

        if (str_contains($normalized, 'RETURN VALUE MUST BE OF TYPE')
            && str_contains($normalized, 'MESSAGE')
            && str_contains($normalized, 'NULL RETURNED')) {
            return $allowTechnical
                ? $message
                : 'Telegram chưa trả về trạng thái xác nhận sau khi gửi. Tin nhắn có thể đã được gửi; hãy kiểm tra nhóm đích trước khi thử lại để tránh gửi trùng.';
        }

        $technicalPatterns = [
            '/\bTYPEERROR\b/i',
            '/\bERROR EXCEPTION\b/i',
            '/\bSQLSTATE\b/i',
            '/\bPDO(?:EXCEPTION)?\b/i',
            '/\bRETURN VALUE MUST BE OF TYPE\b/i',
            '/\bMUST BE OF TYPE\b/i',
            '/\bUNDEFINED (?:VARIABLE|ARRAY KEY|PROPERTY|METHOD)\b/i',
            '/\bCALL TO (?:A MEMBER FUNCTION|UNDEFINED METHOD)\b/i',
            '/\bSYNTAX ERROR\b/i',
            '/\bSTACK TRACE\b/i',
            '/(?:^|\s)(?:[A-Za-z_][A-Za-z0-9_]*\\\\){2,}[A-Za-z_][A-Za-z0-9_]*/',
            '/(?:^|[\\/])[A-Za-z0-9_.-]+\.php(?::\d+)?/i',
        ];

        foreach ($technicalPatterns as $pattern) {
            if (preg_match($pattern, $message) === 1) {
                return $allowTechnical
                    ? $message
                    : 'Không thể hoàn tất thao tác với Telegram lúc này. Vui lòng kiểm tra trạng thái tài khoản và thử lại sau.';
            }
        }

        return $message;
    }
}

if (!function_exists('safety_event_label')) {
    function safety_event_label(?string $eventType): string
    {
        return match ((string) $eventType) {
            'mode_changed' => 'Thay đổi chế độ',
            'risk_acknowledged' => 'Xác nhận chấp nhận rủi ro',
            'permission_granted' => 'Cấp quyền điều chỉnh chế độ',
            'permission_revoked' => 'Thu hồi quyền điều chỉnh chế độ',
            'queue_released' => 'Cập nhật lại lịch gửi',
            'circuit_breaker_opened' => 'Kích hoạt tạm dừng bảo vệ',
            'circuit_breaker_closed' => 'Kết thúc tạm dừng bảo vệ',
            'forced_safe_mode' => 'Buộc chuyển về chế độ an toàn',
            default => 'Cập nhật chính sách an toàn',
        };
    }
}

if (!function_exists('pagination_url')) {
    function pagination_url(int $page, array $overrides = []): string
    {
        $query = request()->queryParams();
        unset($query['page']);

        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
                continue;
            }

            $query[$key] = $value;
        }

        $query['page'] = max(1, $page);
        $queryString = http_build_query($query);
        $base = url(request()->path());

        return $queryString === '' ? $base : $base . '?' . $queryString;
    }
}

if (!function_exists('pagination_series')) {
    function pagination_series(array $pagination, int $side = 1): array
    {
        $current = (int) ($pagination['page'] ?? 1);
        $totalPages = max(1, (int) ($pagination['total_pages'] ?? 1));

        if ($totalPages <= 7) {
            return range(1, $totalPages);
        }

        $pages = [1];
        $start = max(2, $current - $side);
        $end = min($totalPages - 1, $current + $side);

        if ($start > 2) {
            $pages[] = '...';
        }

        for ($page = $start; $page <= $end; $page++) {
            $pages[] = $page;
        }

        if ($end < $totalPages - 1) {
            $pages[] = '...';
        }

        $pages[] = $totalPages;

        return $pages;
    }
}

if (!function_exists('pagination_per_page')) {
    function pagination_per_page(int $default = 20, array $allowed = [10, 15, 20, 30, 50, 100]): int
    {
        $requested = (int) request()->query('per_page', $default);

        if (!in_array($requested, $allowed, true)) {
            return $default;
        }

        return $requested;
    }
}

if (!function_exists('fmt_vnd')) {
    function fmt_vnd(int|float|string $amount): string
    {
        return number_format((int) round((float) $amount), 0, ',', '.') . ' đ';
    }
}
