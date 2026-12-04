<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class CronExpression
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $parsedCache = [];

    public function isDue(string $expression, DateTimeImmutable $date): bool
    {
        foreach ($this->parseMany($expression) as $parts) {
            if ($this->matches($parts, $date)) {
                return true;
            }
        }

        return false;
    }

    public function nextRun(string $expression, DateTimeImmutable $after, string $timezone): DateTimeImmutable
    {
        $tz = new DateTimeZone($timezone);
        $nextRuns = [];

        foreach ($this->parseMany($expression) as $parts) {
            $nextRuns[] = $this->nextRunForParts($parts, $after, $tz);
        }

        usort($nextRuns, static fn (DateTimeImmutable $left, DateTimeImmutable $right): int => $left <=> $right);

        return $nextRuns[0] ?? throw new InvalidArgumentException('Không tìm được lần chạy kế tiếp cho cron expression.');
    }

    public function validate(string $expression): void
    {
        $this->parseMany($expression);
    }

    private function nextRunForParts(array $parts, DateTimeImmutable $after, DateTimeZone $timezone): DateTimeImmutable
    {
        $localAfter = $after->setTimezone($timezone);
        $candidate = $localAfter->setTime(
            (int) $localAfter->format('H'),
            (int) $localAfter->format('i'),
            0
        )->modify('+1 minute');
        $maxYear = (int) $candidate->format('Y') + 5;

        for ($i = 0; $i < 10000; $i++) {
            $year = (int) $candidate->format('Y');
            if ($year > $maxYear) {
                break;
            }

            $month = (int) $candidate->format('n');
            if (!isset($parts['month']['map'][$month])) {
                $nextMonth = $this->nextAllowedValue($parts['month']['values'], $month);
                if ($nextMonth !== null) {
                    $candidate = $candidate->setDate($year, $nextMonth, 1)->setTime(0, 0, 0);
                } else {
                    $candidate = $candidate->setDate($year + 1, $parts['month']['values'][0], 1)->setTime(0, 0, 0);
                }
                continue;
            }

            $day = (int) $candidate->format('j');
            $weekday = (int) $candidate->format('w');
            $dayMatch = isset($parts['day']['map'][$day]);
            $weekdayMatch = isset($parts['weekday']['map'][$weekday]);
            $dayOk = (!$parts['day']['all'] && !$parts['weekday']['all'])
                ? ($dayMatch || $weekdayMatch)
                : ($dayMatch && $weekdayMatch);

            if (!$dayOk) {
                $candidate = $candidate->setTime(0, 0, 0)->modify('+1 day');
                continue;
            }

            $hour = (int) $candidate->format('G');
            if (!isset($parts['hour']['map'][$hour])) {
                $nextHour = $this->nextAllowedValue($parts['hour']['values'], $hour);
                if ($nextHour !== null) {
                    $candidate = $candidate->setTime($nextHour, 0, 0);
                } else {
                    $candidate = $candidate->setTime(0, 0, 0)->modify('+1 day');
                }
                continue;
            }

            $minute = (int) $candidate->format('i');
            if (!isset($parts['minute']['map'][$minute])) {
                $nextMinute = $this->nextAllowedValue($parts['minute']['values'], $minute);
                if ($nextMinute !== null) {
                    $candidate = $candidate->setTime($hour, $nextMinute, 0);
                } else {
                    $nextHour = $this->nextAllowedValue($parts['hour']['values'], $hour);
                    if ($nextHour !== null) {
                        $candidate = $candidate->setTime($nextHour, $parts['minute']['values'][0], 0);
                    } else {
                        $candidate = $candidate->setTime(0, 0, 0)->modify('+1 day');
                    }
                }
                continue;
            }

            return $candidate;
        }

        throw new InvalidArgumentException('Không tìm được lần chạy kế tiếp cho cron expression.');
    }

    private function nextAllowedValue(array $sortedValues, int $current): ?int
    {
        foreach ($sortedValues as $value) {
            if ($value > $current) {
                return $value;
            }
        }

        return null;
    }

    private function parseMany(string $expression): array
    {
        $cacheKey = trim($expression);
        if (isset($this->parsedCache[$cacheKey])) {
            return $this->parsedCache[$cacheKey];
        }

        $expressions = preg_split('/\s*\|\s*|\R+/', $cacheKey) ?: [];
        $parsed = [];

        foreach ($expressions as $item) {
            $item = trim($item);

            if ($item === '') {
                continue;
            }

            $parsed[] = $this->parseSingle($item);
        }

        if ($parsed === []) {
            throw new InvalidArgumentException('Cron expression không được để trống.');
        }

        if (count($this->parsedCache) >= 256) {
            $this->parsedCache = [];
        }

        return $this->parsedCache[$cacheKey] = $parsed;
    }

    private function parseSingle(string $expression): array
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($fields) !== 5) {
            throw new InvalidArgumentException('Cron expression phải gồm 5 phần: minute hour day month weekday.');
        }

        return [
            'minute' => $this->expandField($fields[0], 0, 59),
            'hour' => $this->expandField($fields[1], 0, 23),
            'day' => $this->expandField($fields[2], 1, 31),
            'month' => $this->expandField($fields[3], 1, 12),
            'weekday' => $this->expandField($fields[4], 0, 6),
        ];
    }

    private function matches(array $parts, DateTimeImmutable $date): bool
    {
        $minute = (int) $date->format('i');
        $hour = (int) $date->format('G');
        $day = (int) $date->format('j');
        $month = (int) $date->format('n');
        $weekday = (int) $date->format('w');

        $dayStar = $parts['day']['all'];
        $weekdayStar = $parts['weekday']['all'];
        $dayMatch = isset($parts['day']['map'][$day]);
        $weekdayMatch = isset($parts['weekday']['map'][$weekday]);
        $dayRule = (!$dayStar && !$weekdayStar) ? ($dayMatch || $weekdayMatch) : ($dayMatch && $weekdayMatch);

        return isset($parts['minute']['map'][$minute])
            && isset($parts['hour']['map'][$hour])
            && isset($parts['month']['map'][$month])
            && $dayRule;
    }

    private function expandField(string $field, int $min, int $max): array
    {
        $isAll = trim($field) === '*';
        $values = [];

        foreach (explode(',', $field) as $segment) {
            $segment = trim($segment);

            if ($segment === '*') {
                $values = range($min, $max);
                continue;
            }

            $step = 1;
            if (str_contains($segment, '/')) {
                [$segment, $stepValue] = explode('/', $segment, 2);
                $step = max(1, (int) $stepValue);
            }

            if ($segment === '*') {
                $start = $min;
                $end = $max;
            } elseif (str_contains($segment, '-')) {
                [$start, $end] = array_map('intval', explode('-', $segment, 2));
            } else {
                $start = (int) $segment;
                $end = (int) $segment;
            }

            if ($start < $min || $end > $max || $start > $end) {
                throw new InvalidArgumentException('Cron expression không hợp lệ: ' . $field);
            }

            for ($i = $start; $i <= $end; $i += $step) {
                $values[] = $i;
            }
        }

        $values = array_values(array_unique($values));
        sort($values);

        if ($values === []) {
            throw new InvalidArgumentException('Cron expression không hợp lệ: ' . $field);
        }

        return [
            'all' => $isAll,
            'values' => $values,
            'map' => array_fill_keys($values, true),
        ];
    }
}
