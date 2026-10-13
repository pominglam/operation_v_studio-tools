<?php

declare(strict_types=1);

namespace App\Support\StorePreorders;

use Illuminate\Support\Carbon;

/**
 * Store window ends one calendar day before Plamod's due date
 * so staff have 24h to place the distributor preorder.
 */
final class StorePreorderClosingDate
{
    public static function defaultFromPlamodDue(mixed $poDueDate): ?Carbon
    {
        $due = self::parseDay($poDueDate);
        if ($due === null) {
            return null;
        }

        return $due->copy()->subDay();
    }

    /**
     * Plamod PDP closing text is often month/day only (e.g. "Oct 28" inside "Closing in 21 days (Oct 28)").
     * Store window ends one calendar day before that due date, with year rolled forward when needed.
     */
    public static function storeWindowFromPlamodDueText(?string $text): ?string
    {
        $trimmed = trim((string) $text);
        if ($trimmed === '') {
            return null;
        }

        $due = self::parseDay($trimmed);
        if ($due === null) {
            return null;
        }

        $dueYmd = StorePreorderFutureEta::normalize($due->toDateString());
        if ($dueYmd === null) {
            return null;
        }

        return Carbon::parse($dueYmd, 'America/Toronto')
            ->startOfDay()
            ->subDay()
            ->toDateString();
    }

    public static function parseDay(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->copy()->timezone('America/Toronto')->startOfDay();
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return Carbon::parse($trimmed, 'America/Toronto')->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
