<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\MigrationService;

class SuperAdminMigrationController extends Controller
{
    public function index(Request $request): void
    {
        $report = (new MigrationService(app()->db()->pdo()))->report();
        $items = (array) ($report['items'] ?? []);
        $pendingItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => empty($item['executed'])
        ));

        $totalCount = count($items);
        $pendingCount = count($pendingItems);
        $executedCount = $totalCount - $pendingCount;
        $progress = $totalCount > 0 ? (int) round(($executedCount / $totalCount) * 100) : 100;

        $statusFilter = trim((string) $request->query('status', 'all'));
        if (!in_array($statusFilter, ['all', 'pending', 'executed'], true)) {
            $statusFilter = 'all';
        }

        $historyItems = array_reverse($items);
        if ($statusFilter === 'pending') {
            $historyItems = array_values(array_filter(
                $historyItems,
                static fn (array $item): bool => empty($item['executed'])
            ));
        } elseif ($statusFilter === 'executed') {
            $historyItems = array_values(array_filter(
                $historyItems,
                static fn (array $item): bool => !empty($item['executed'])
            ));
        }

        $pendingOrderByVersion = [];
        foreach ($pendingItems as $index => $pendingItem) {
            $pendingOrderByVersion[(string) ($pendingItem['version'] ?? '')] = $index + 1;
        }

        $migrateToken = (string) config('services.tokens.migrate', '');
        $cronToken = (string) config('services.tokens.cron', '');

        $this->render('admin/migrations', [
            'title' => 'Quản lý migration',
            'currentVersion' => $report['current_version'] ?? null,
            'items' => $items,
            'pendingItems' => $pendingItems,
            'historyItems' => $historyItems,
            'pendingOrderByVersion' => $pendingOrderByVersion,
            'totalCount' => $totalCount,
            'executedCount' => $executedCount,
            'pendingCount' => $pendingCount,
            'progress' => $progress,
            'statusFilter' => $statusFilter,
            'systemEndpoints' => [
                'migrate_all' => url('/system/migrate?token=' . rawurlencode($migrateToken)),
                'migrate_base' => url('/system/migrate?token=' . rawurlencode($migrateToken) . '&version='),
                'cron' => url('/cron/run?token=' . rawurlencode($cronToken)),
            ],
        ]);
    }

    public function run(Request $request): void
    {
        $returnTo = trim((string) $request->input('return_to', '/admin/migrations'));
        if (!in_array($returnTo, ['/', '/admin/migrations'], true)) {
            $returnTo = '/admin/migrations';
        }

        $rawVersion = trim((string) $request->input('version', ''));
        $targetVersion = $rawVersion !== '' ? $rawVersion : null;

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $service = new MigrationService(app()->db()->pdo());

        if ($targetVersion !== null && !$service->hasVersion($targetVersion)) {
            $this->redirectWith($returnTo, error: 'Phiên bản migration không hợp lệ.');
        }

        $nameByVersion = [];
        try {
            $report = $service->report();
            foreach ((array) ($report['items'] ?? []) as $item) {
                $ver = (string) ($item['version'] ?? '');
                if ($ver !== '') {
                    $nameByVersion[$ver] = (string) ($item['name'] ?? '');
                }
            }
        } catch (\Throwable) {
            $nameByVersion = [];
        }

        try {
            $result = $service->migrate($targetVersion);
            $applied = (array) ($result['applied_versions'] ?? []);

            if ($applied === []) {
                $message = $targetVersion !== null
                    ? 'Tất cả migration đến v' . $targetVersion . ' đã được thực thi trước đó.'
                    : 'Tất cả migration đã được thực thi. Không có migration nào chờ chạy.';
            } else {
                $useDetailedLabels = count($applied) <= 3;
                $labels = array_map(static function (mixed $ver) use ($nameByVersion, $useDetailedLabels): string {
                    $verStr = (string) $ver;
                    $name = $nameByVersion[$verStr] ?? '';
                    if ($useDetailedLabels && $name !== '') {
                        return 'v' . $verStr . ' (' . $name . ')';
                    }

                    return 'v' . $verStr;
                }, $applied);

                $message = 'Đã chạy thành công ' . count($applied) . ' migration: ' . implode(', ', $labels) . '.';
            }

            $this->redirectWith($returnTo, success: $message, payload: ['migration' => $result]);
        } catch (\Throwable $exception) {
            $this->redirectWith($returnTo, error: $exception->getMessage());
        }
    }
}
