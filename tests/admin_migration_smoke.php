<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Router;
use App\Core\View;
use App\Services\MigrationService;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$app = Application::boot(base_path());
$db = $app->db();

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// 1. MigrationService helpers & idempotent migrate()
$migrationService = new MigrationService($db->pdo());
$report = $migrationService->report();
$items = (array) ($report['items'] ?? []);

$assert($items !== [], 'Expected at least one migration in report()');
$assert($migrationService->hasVersion('28'), 'Expected migration version 28 to exist');
$assert(!$migrationService->hasVersion('99999'), 'Expected unknown migration version 99999 to return false');

$pendingBefore = count(array_filter($items, static fn (array $item): bool => empty($item['executed'])));
$assert($migrationService->pendingCount() === $pendingBefore, 'pendingCount() must match report() pending items');

if ($pendingBefore === 0) {
    $idempotent = $migrationService->migrate();
    $assert(($idempotent['applied_versions'] ?? []) === [], 'Expected no applied_versions when already up to date');
}

// 2. Route registration & middleware
$router = $app->router();
$routesProp = new ReflectionProperty(Router::class, 'routes');
$routes = $routesProp->getValue($router);

$getMigrationRoute = $routes['GET']['/admin/migrations'] ?? null;
$postMigrationRunRoute = $routes['POST']['/admin/migrations/run'] ?? null;

$assert(is_array($getMigrationRoute), 'GET /admin/migrations route must be registered');
$assert(($getMigrationRoute['middleware'] ?? []) === ['auth', 'super_admin'], 'GET /admin/migrations must require auth and super_admin');
$assert(is_array($postMigrationRunRoute), 'POST /admin/migrations/run route must be registered');
$assert(($postMigrationRunRoute['middleware'] ?? []) === ['auth', 'super_admin'], 'POST /admin/migrations/run must require auth and super_admin');

// 3. View rendering: views/admin/migrations.php with pending migration
$simulatedPendingItems = [
    [
        'version' => '27',
        'name' => 'add_saved_message_snapshots',
        'legacy_versions' => [],
        'executed' => true,
        'executed_at' => '2026-11-04 01:42:00',
    ],
    [
        'version' => '28',
        'name' => 'add_self_service_billing',
        'legacy_versions' => [],
        'executed' => false,
        'executed_at' => null,
    ],
];

$migrationsViewHtml = View::make('admin/migrations', [
    'title' => 'Quản lý migration',
    'currentVersion' => '27',
    'items' => $simulatedPendingItems,
    'pendingItems' => [$simulatedPendingItems[1]],
    'historyItems' => array_reverse($simulatedPendingItems),
    'pendingOrderByVersion' => ['28' => 1],
    'totalCount' => 2,
    'executedCount' => 1,
    'pendingCount' => 1,
    'progress' => 50,
    'statusFilter' => 'all',
    'systemEndpoints' => [
        'migrate_all' => url('/system/migrate?token=test'),
        'migrate_base' => url('/system/migrate?token=test&version='),
        'cron' => url('/cron/run?token=test'),
    ],
], '');

$assert(str_contains($migrationsViewHtml, '/admin/migrations/run'), 'Admin migrations view must contain run form action');
$assert(str_contains($migrationsViewHtml, 'name="_token"'), 'Admin migrations view must contain CSRF token');
$assert(str_contains($migrationsViewHtml, 'data-ajax-form'), 'Admin migrations view must use data-ajax-form');
$assert(str_contains($migrationsViewHtml, 'Chạy v28'), 'Admin migrations view must show direct run button for v28');
$assert(str_contains($migrationsViewHtml, 'status=pending'), 'Admin migrations view must include pending filter link');

// 4. View rendering: views/admin/migrations.php when all executed
$migrationsUpToDateHtml = View::make('admin/migrations', [
    'title' => 'Quản lý migration',
    'currentVersion' => '28',
    'items' => [$simulatedPendingItems[0]],
    'pendingItems' => [],
    'historyItems' => [$simulatedPendingItems[0]],
    'pendingOrderByVersion' => [],
    'totalCount' => 1,
    'executedCount' => 1,
    'pendingCount' => 0,
    'progress' => 100,
    'statusFilter' => 'all',
    'systemEndpoints' => [
        'migrate_all' => url('/system/migrate?token=test'),
        'migrate_base' => url('/system/migrate?token=test&version='),
        'cron' => url('/cron/run?token=test'),
    ],
], '');

$assert(!str_contains($migrationsUpToDateHtml, 'Chạy tất cả chờ'), 'Up-to-date migrations view must not show run-all button');

// 5. View rendering: views/dashboard/index.php as super admin with pending migration
$dashboardHtml = View::make('dashboard/index', [
    'title' => 'Tổng quan',
    'isSuperAdmin' => true,
    'stats' => [
        'admins_total' => 1,
        'admins_active' => 1,
        'admins_expired' => 0,
        'admins_inactive' => 0,
        'accounts' => 1,
        'groups' => 1,
        'templates' => 1,
        'schedules' => 1,
    ],
    'recentLogs' => [],
    'systemEndpoints' => [
        'cron' => url('/cron/run?token=test'),
        'migrate_base' => url('/system/migrate?token=test&version='),
    ],
    'migrationReport' => [
        'current_version' => '27',
        'items' => $simulatedPendingItems,
    ],
], '');

$assert(str_contains($dashboardHtml, '/admin/migrations/run'), 'Dashboard view must contain /admin/migrations/run action');
$assert(str_contains($dashboardHtml, '/admin/migrations'), 'Dashboard view must link to /admin/migrations');
$assert(str_contains($dashboardHtml, 'Chạy 1 migration chờ'), 'Dashboard health card must show run pending button');
$assert(str_contains($dashboardHtml, 'dashboard-migration-actions'), 'Dashboard migration list must render action wrapper for pending items');

echo "admin_migration_smoke: ok\n";
