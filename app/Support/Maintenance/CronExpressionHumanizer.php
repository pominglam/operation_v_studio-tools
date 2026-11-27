<?php

declare(strict_types=1);

namespace App\Support\Maintenance;

final class CronExpressionHumanizer
{
    public static function summarize(string $expression, string $timezone): string
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($parts) !== 5) {
            return $expression;
        }

        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $parts;

        if ($minute === '*' && $hour === '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*') {
            return 'Every minute';
        }

        if ($minute === '0' && $hour === '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*') {
            return 'Hourly (top of hour)';
        }

        if ($minute !== '*' && $hour !== '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*') {
            return sprintf('Daily at %s:%s %s', self::padHour($hour), self::padMinute($minute), $timezone);
        }

        if ($minute !== '*' && $hour !== '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek !== '*') {
            $dow = self::dayOfWeekLabel($dayOfWeek);

            return sprintf('Weekly (%s) at %s:%s %s', $dow, self::padHour($hour), self::padMinute($minute), $timezone);
        }

        return $expression;
    }

    private static function padHour(string $hour): string
    {
        if ($hour === '*') {
            return '*';
        }

        return str_pad((string) ((int) $hour), 2, '0', STR_PAD_LEFT);
    }

    private static function padMinute(string $minute): string
    {
        if ($minute === '*') {
            return '*';
        }

        return str_pad((string) ((int) $minute), 2, '0', STR_PAD_LEFT);
    }

    private static function dayOfWeekLabel(string $dayOfWeek): string
    {
        return match ((int) $dayOfWeek) {
            0 => 'Sunday',
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            default => 'day '.$dayOfWeek,
        };
    }
}
