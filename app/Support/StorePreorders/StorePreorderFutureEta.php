<?php

declare(strict_types=1);

namespace App\Support\StorePreorders;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Plamod and crawlers often emit month/day without a year (e.g. Jul 15 → current year).
 * Store and storefront ETAs must never display a date before today in Toronto.
 */
final class StorePreorderFutureEta
{
    private const int MAX_YEAR_BUMPS = 10;

    public static function normalize(mixed $value): ?string
    {
        $day = self::toDateString($value);
        if ($day === null) {
            return null;
        }

        $date = Carbon::parse($day, 'America/Toronto')->startOfDay();
        $today = Carbon::now('America/Toronto')->startOfDay();
        $bumps = 0;
        while ($date->lt($today) && $bumps < self::MAX_YEAR_BUMPS) {
            $date = $date->copy()->addYear();
            $bumps++;
        }

        return $date->toDateString();
    }

    public static function normalizeCarbon(?Carbon $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        $normalized = self::normalize($value->toDateString());
        if ($normalized === null) {
            return null;
        }

        return Carbon::parse($normalized, 'America/Toronto')->startOfDay();
    }

    private static function toDateString(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', trim($value)) === 1) {
            return substr(trim($value), 0, 10);
        }

        return null;
    }
}
