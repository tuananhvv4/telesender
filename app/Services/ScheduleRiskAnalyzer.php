<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\CronExpression;
use DateTimeImmutable;
use DateTimeZone;

class ScheduleRiskAnalyzer
{
    public function __construct(
        private readonly CronExpression $cron,
        private readonly AccountSafetyPolicyService $safety
    ) {
    }

    public function analyzeScheduleRisk(
        string $expression,
        string $timezone,
        int $targetCount = 1,
        ?array $account = null
    ): array {
        $localNow = new DateTimeImmutable('now', new DateTimeZone($timezone));
        $cursor = $localNow;
        $occurrences = [];

        for ($i = 0; $i < 1500; $i++) {
            $cursor = $this->cron->nextRun($expression, $cursor, $timezone);
            $occurrences[] = $cursor;

            if ($cursor >= $localNow->modify('+24 hours')) {
                break;
            }
        }

        $runsPerDay = count(array_filter(
            $occurrences,
            static fn (DateTimeImmutable $occurrence): bool => $occurrence <= $localNow->modify('+24 hours')
        )) * max(1, $targetCount);
        $occurrencesInDay = array_values(array_filter(
            $occurrences,
            static fn (DateTimeImmutable $occurrence): bool => $occurrence <= $localNow->modify('+24 hours')
        ));
        $maxRunsPerHour = $occurrences !== [] ? max(1, $targetCount) : 0;
        $windowStart = 0;

        for ($windowEnd = 0, $length = count($occurrencesInDay); $windowEnd < $length; $windowEnd++) {
            while (
                $windowStart < $windowEnd
                && ($occurrencesInDay[$windowEnd]->getTimestamp() - $occurrencesInDay[$windowStart]->getTimestamp()) >= 3600
            ) {
                $windowStart++;
            }

            $maxRunsPerHour = max(
                $maxRunsPerHour,
                ($windowEnd - $windowStart + 1) * max(1, $targetCount)
            );
        }

        $minGapMinutes = null;
        for ($i = 1, $length = count($occurrences); $i < $length; $i++) {
            $gap = (int) floor(($occurrences[$i]->getTimestamp() - $occurrences[$i - 1]->getTimestamp()) / 60);
            $minGapMinutes = $minGapMinutes === null ? $gap : min($minGapMinutes, $gap);
        }

        $blockRuns = (int) config('safety.schedule_limits.block_runs_per_day', 48);
        $highRuns = (int) config('safety.schedule_limits.high_runs_per_day', 24);
        $warnRuns = (int) config('safety.schedule_limits.warn_runs_per_day', 12);
        $highGap = (int) config('safety.schedule_limits.high_min_gap_minutes', 30);
        $warnGap = (int) config('safety.schedule_limits.warn_min_gap_minutes', 60);
        $policy = $this->safety->resolvedPolicy($account ?? ['safety_mode' => AccountSafetyPolicyService::MODE_SAFE]);
        $hourlyLimit = $policy['hourly_limit'];
        $dailyLimit = $policy['daily_limit'];
        $policyMinGap = (int) $policy['min_gap_minutes'];

        $risk = 'safe';
        $message = 'Mật độ lịch gửi đang ở mức an toàn.';

        if ($minGapMinutes !== null && $minGapMinutes < $policyMinGap) {
            $risk = 'blocked';
            $message = 'Khoảng cách giữa các lần chạy thấp hơn mức tối thiểu ' . $policyMinGap . ' phút của chế độ account hiện tại.';
        } elseif (
            ($hourlyLimit !== null && $maxRunsPerHour > $hourlyLimit)
            || ($dailyLimit !== null && $runsPerDay > $dailyLimit)
        ) {
            $risk = 'blocked';
            $message = 'Số lượt gửi theo nhóm vượt giới hạn theo giờ hoặc theo ngày của chế độ account hiện tại.';
        } elseif ($runsPerDay > $blockRuns || ($minGapMinutes !== null && $minGapMinutes < $highGap)) {
            $risk = 'high';
            $message = 'Lịch này có mật độ rất cao. Account đang cho phép lưu nhưng cần theo dõi sát cảnh báo từ Telegram.';
        } elseif ($runsPerDay > $highRuns) {
            $risk = 'high';
            $message = 'Lịch gửi khá dày. Hệ thống sẽ tự giới hạn theo account để giảm rủi ro.';
        } elseif ($runsPerDay > $warnRuns || ($minGapMinutes !== null && $minGapMinutes < $warnGap)) {
            $risk = 'medium';
            $message = 'Lịch này tương đối dày. Nên dùng account phụ và tránh lặp nội dung quá giống nhau.';
        }

        return [
            'risk' => $risk,
            'runs_per_day' => $runsPerDay,
            'max_runs_per_hour' => $maxRunsPerHour,
            'min_gap_minutes' => $minGapMinutes,
            'message' => $message,
            'safety_mode' => (string) $policy['mode'],
            'safety_mode_label' => $this->safety->modeLabel((string) $policy['mode']),
            'policy_min_gap_minutes' => $policyMinGap,
            'hourly_limit' => $hourlyLimit,
            'daily_limit' => $dailyLimit,
        ];
    }

    public function analyzeAccountScheduleRisk(array $schedules): array
    {
        $activeSchedules = array_values(array_filter(
            $schedules,
            static fn (array $schedule): bool => (string) ($schedule['status'] ?? 'active') === 'active'
        ));

        $pausedCount = count($schedules) - count($activeSchedules);
        $policy = $this->safety->resolvedPolicy($activeSchedules[0] ?? ['safety_mode' => 'safe']);
        $minGapLimit = (int) $policy['min_gap_minutes'];
        $hourlyLimit = $policy['hourly_limit'];
        $dailyLimit = $policy['daily_limit'];

        if ($activeSchedules === []) {
            return [
                'risk' => 'safe',
                'message' => 'Chưa có schedule active nào trên account này.',
                'active_schedule_count' => 0,
                'paused_schedule_count' => $pausedCount,
                'runs_per_day' => 0,
                'min_gap_minutes' => null,
                'max_runs_per_hour' => 0,
                'conflict_pairs' => 0,
                'same_minute_pairs' => 0,
                'queue_likely' => false,
                'safety_mode' => (string) $policy['mode'],
                'safety_mode_label' => $this->safety->modeLabel((string) $policy['mode']),
                'hourly_limit' => $hourlyLimit,
                'daily_limit' => $dailyLimit,
                'policy_min_gap_minutes' => $minGapLimit,
                'next_occurrences' => [],
            ];
        }

        $occurrences = $this->collectAccountOccurrences($activeSchedules);
        $runsPerDay = count($occurrences);
        $minGapMinutes = null;
        $conflictPairs = 0;
        $sameMinutePairs = 0;

        for ($i = 1, $length = count($occurrences); $i < $length; $i++) {
            $gap = (int) floor(($occurrences[$i]['utc']->getTimestamp() - $occurrences[$i - 1]['utc']->getTimestamp()) / 60);
            $sameBatch = (string) ($occurrences[$i]['batch_key'] ?? '') !== ''
                && (string) ($occurrences[$i]['batch_key'] ?? '') === (string) ($occurrences[$i - 1]['batch_key'] ?? '');

            if ($sameBatch) {
                continue;
            }

            $minGapMinutes = $minGapMinutes === null ? $gap : min($minGapMinutes, $gap);

            if ($gap < $minGapLimit) {
                $conflictPairs++;
            }

            if ($gap === 0) {
                $sameMinutePairs++;
            }
        }

        $maxRunsPerHour = 0;
        $windowStart = 0;
        $countOccurrences = count($occurrences);

        for ($windowEnd = 0; $windowEnd < $countOccurrences; $windowEnd++) {
            while (
                $windowStart < $windowEnd &&
                ($occurrences[$windowEnd]['utc']->getTimestamp() - $occurrences[$windowStart]['utc']->getTimestamp()) >= 3600
            ) {
                $windowStart++;
            }

            $maxRunsPerHour = max($maxRunsPerHour, $windowEnd - $windowStart + 1);
        }

        $queueLikely = ($minGapMinutes !== null && $minGapMinutes < $minGapLimit)
            || ($hourlyLimit !== null && $maxRunsPerHour > $hourlyLimit)
            || ($dailyLimit !== null && $runsPerDay > $dailyLimit);

        $risk = 'safe';
        $message = 'Tổng lịch của account này đang nằm trong giới hạn an toàn.';

        if (
            $sameMinutePairs > 0
            || ($hourlyLimit !== null && $maxRunsPerHour > $hourlyLimit)
            || ($dailyLimit !== null && $runsPerDay > $dailyLimit)
        ) {
            $risk = 'high';
            $message = 'Có dấu hiệu quá tải theo account. Một số lịch có thể bị dời bởi hàng đợi hoặc guard an toàn.';
        } elseif ($conflictPairs > 0) {
            $risk = 'medium';
            $message = 'Một vài mốc giờ đang quá sát nhau trên cùng account. App sẽ phải xếp hàng để giữ khoảng cách an toàn.';
        }

        return [
            'risk' => $risk,
            'message' => $message,
            'active_schedule_count' => count($activeSchedules),
            'paused_schedule_count' => $pausedCount,
            'runs_per_day' => $runsPerDay,
            'min_gap_minutes' => $minGapMinutes,
            'max_runs_per_hour' => $maxRunsPerHour,
            'conflict_pairs' => $conflictPairs,
            'same_minute_pairs' => $sameMinutePairs,
            'queue_likely' => $queueLikely,
            'safety_mode' => (string) $policy['mode'],
            'safety_mode_label' => $this->safety->modeLabel((string) $policy['mode']),
            'hourly_limit' => $hourlyLimit,
            'daily_limit' => $dailyLimit,
            'policy_min_gap_minutes' => $minGapLimit,
            'next_occurrences' => array_map(
                static fn (array $occurrence): array => [
                    'label' => $occurrence['local']->format('d/m H:i'),
                    'group_title' => (string) ($occurrence['group_title'] ?? ''),
                    'template_name' => (string) ($occurrence['template_name'] ?? ''),
                    'timezone' => (string) ($occurrence['timezone'] ?? ''),
                ],
                array_slice($occurrences, 0, 6)
            ),
        ];
    }

    private function collectAccountOccurrences(array $schedules): array
    {
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $horizonUtc = $nowUtc->modify('+24 hours');
        $occurrences = [];

        foreach ($schedules as $schedule) {
            $expression = trim((string) ($schedule['cron_expression'] ?? ''));
            $timezone = trim((string) ($schedule['timezone'] ?? 'UTC'));

            if ($expression === '' || $timezone === '') {
                continue;
            }

            $cursor = $nowUtc;
            $targetGroups = is_array($schedule['target_groups'] ?? null) && $schedule['target_groups'] !== []
                ? $schedule['target_groups']
                : [['title' => (string) ($schedule['group_title'] ?? '')]];

            for ($i = 0; $i < 120; $i++) {
                $nextLocal = $this->cron->nextRun($expression, $cursor, $timezone);
                $nextUtc = $nextLocal->setTimezone(new DateTimeZone('UTC'));

                if ($nextUtc > $horizonUtc) {
                    break;
                }

                foreach ($targetGroups as $targetGroup) {
                    $occurrences[] = [
                        'utc' => $nextUtc,
                        'local' => $nextLocal,
                        'batch_key' => (int) ($schedule['id'] ?? 0) . ':' . $nextUtc->format('Y-m-d H:i:s'),
                        'group_title' => $targetGroup['title'] ?? null,
                        'template_name' => $schedule['template_name'] ?? null,
                        'timezone' => $timezone,
                    ];
                }

                $cursor = $nextUtc;
            }
        }

        usort(
            $occurrences,
            static fn (array $left, array $right): int => $left['utc'] <=> $right['utc']
        );

        return $occurrences;
    }
}
