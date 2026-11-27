<?php

declare(strict_types=1);

namespace App\Support\EventRsvp;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class EventRsvpClock
{
    public static function timezone(): string
    {
        return (string) config('event_rsvp.timezone', 'America/Toronto');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function parseMontreal(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::timezone())->timezone(self::timezone());
    }

    public static function asMontreal(CarbonInterface $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->timezone(self::timezone());
    }

    public static function changesLockedForEventDate(CarbonInterface $eventDate, ?CarbonInterface $now = null): bool
    {
        $now = $now ?? self::now();
        $lockAt = CarbonImmutable::parse($eventDate->format('Y-m-d'), self::timezone())->startOfDay();

        return $now->greaterThanOrEqualTo($lockAt);
    }
}
