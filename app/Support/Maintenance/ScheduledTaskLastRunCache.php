<?php

declare(strict_types=1);

namespace App\Support\Maintenance;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final class ScheduledTaskLastRunCache
{
    private const string PREFIX = 'maintenance:schedule:last_run:';

    public static function record(string $taskKey, Carbon $at, string $outcome): void
    {
        Cache::forever(self::PREFIX.$taskKey, [
            'at' => $at->toIso8601String(),
            'outcome' => $outcome,
        ]);
    }

    /**
     * @return array{at: string, outcome: string}|null
     */
    public static function get(string $taskKey): ?array
    {
        $payload = Cache::get(self::PREFIX.$taskKey);

        if (! is_array($payload) || ! isset($payload['at'], $payload['outcome'])) {
            return null;
        }

        return [
            'at' => (string) $payload['at'],
            'outcome' => (string) $payload['outcome'],
        ];
    }
}
