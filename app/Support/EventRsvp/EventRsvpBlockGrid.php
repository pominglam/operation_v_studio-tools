<?php

declare(strict_types=1);

namespace App\Support\EventRsvp;

use Carbon\CarbonInterface;

final class EventRsvpBlockGrid
{
    public static function blockMinutes(): int
    {
        return max(1, (int) config('event_rsvp.block_minutes', 30));
    }

    public static function floorToBlock(CarbonInterface $instant): CarbonInterface
    {
        $minutes = self::blockMinutes();
        $copy = $instant->copy()->seconds(0)->micro(0);
        $remainder = (int) $copy->minute % $minutes;
        if ($remainder !== 0) {
            $copy = $copy->subMinutes($remainder);
        }

        return $copy;
    }

    public static function ceilToBlock(CarbonInterface $instant): CarbonInterface
    {
        $floored = self::floorToBlock($instant);
        if ($floored->equalTo($instant->copy()->seconds(0)->micro(0))) {
            return $floored;
        }

        return $floored->addMinutes(self::blockMinutes());
    }

    /**
     * @return list<CarbonInterface>
     */
    public static function blocksCoveringRange(CarbonInterface $rangeStart, CarbonInterface $rangeEnd): array
    {
        if ($rangeEnd->lessThanOrEqualTo($rangeStart)) {
            return [];
        }

        $cursor = self::floorToBlock($rangeStart);
        $end = self::ceilToBlock($rangeEnd);
        $blocks = [];
        $step = self::blockMinutes();

        while ($cursor->lessThan($end)) {
            $blocks[] = $cursor->copy();
            $cursor = $cursor->addMinutes($step);
        }

        return $blocks;
    }
}
