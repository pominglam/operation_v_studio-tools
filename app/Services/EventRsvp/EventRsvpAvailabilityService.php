<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Support\EventRsvp\EventRsvpBlockGrid;
use App\Support\EventRsvp\EventRsvpClock;
use Carbon\CarbonInterface;

final class EventRsvpAvailabilityService
{
    public function __construct(
        private readonly EventRsvpCapacityService $capacity,
        private readonly EventRsvpReservationRulesService $rules,
    ) {}

    /**
     * @return array{available: bool, alternative_starts: list<string>}
     */
    public function evaluate(
        EventRsvpOpening $opening,
        int $partySize,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?EventRsvpReservation $ignore = null,
    ): array {
        $this->rules->assertScheduleValid($opening, $partySize, $startsAt, $endsAt);

        $available = $this->capacity->canAccommodate($opening, $partySize, $startsAt, $endsAt, $ignore);

        return [
            'available' => $available,
            'alternative_starts' => $available
                ? []
                : $this->suggestAlternativeStarts($opening, $partySize, $startsAt, $endsAt, $ignore),
        ];
    }

    /**
     * @return list<string> ISO-8601 Montreal starts
     */
    public function suggestAlternativeStarts(
        EventRsvpOpening $opening,
        int $partySize,
        CarbonInterface $preferredStart,
        CarbonInterface $endsAt,
        ?EventRsvpReservation $ignore = null,
        int $limit = 3,
    ): array {
        $durationMinutes = max(
            EventRsvpBlockGrid::blockMinutes(),
            $preferredStart->diffInMinutes($endsAt),
        );
        $windowStart = EventRsvpBlockGrid::floorToBlock($opening->starts_at);
        $windowEnd = $opening->ends_at;
        $cursor = $windowStart->copy();
        $candidates = [];

        while ($cursor->lessThan($windowEnd)) {
            $candidateEnd = $cursor->copy()->addMinutes($durationMinutes);
            if ($candidateEnd->greaterThan($windowEnd)) {
                break;
            }

            if ($this->capacity->canAccommodate($opening, $partySize, $cursor, $candidateEnd, $ignore)) {
                $candidates[] = $cursor->copy();
            }

            $cursor = $cursor->addMinutes(EventRsvpBlockGrid::blockMinutes());
        }

        usort($candidates, static function (CarbonInterface $a, CarbonInterface $b) use ($preferredStart): int {
            return abs($a->diffInSeconds($preferredStart)) <=> abs($b->diffInSeconds($preferredStart));
        });

        $out = [];
        foreach (array_slice($candidates, 0, $limit) as $instant) {
            $out[] = $instant->timezone(EventRsvpClock::timezone())->toIso8601String();
        }

        return $out;
    }

    /**
     * Every capacity-fitting (start, end) pair for a party size on this opening (30-minute grid).
     *
     * @return list<array{starts_at: string, ends_at: string, duration_minutes: int}>
     */
    public function listFitSlots(
        EventRsvpOpening $opening,
        int $partySize,
        ?EventRsvpReservation $ignore = null,
    ): array {
        if ($partySize < 1 || $partySize > $opening->max_party_size) {
            return [];
        }

        $step = EventRsvpBlockGrid::blockMinutes();
        $windowStart = EventRsvpBlockGrid::floorToBlock($opening->starts_at);
        $windowEnd = $opening->ends_at->copy();
        $maxDuration = $opening->max_duration_minutes;
        $slots = [];
        $startCursor = $windowStart->copy();

        while ($startCursor->lessThan($windowEnd)) {
            $endCursor = $startCursor->copy()->addMinutes($step);
            while ($endCursor->lessThanOrEqualTo($windowEnd)) {
                $duration = (int) $startCursor->diffInMinutes($endCursor);
                if ($maxDuration !== null && $duration > $maxDuration) {
                    break;
                }

                if ($this->capacity->canAccommodate($opening, $partySize, $startCursor, $endCursor, $ignore)) {
                    $slots[] = [
                        'starts_at' => $startCursor->timezone(EventRsvpClock::timezone())->toIso8601String(),
                        'ends_at' => $endCursor->timezone(EventRsvpClock::timezone())->toIso8601String(),
                        'duration_minutes' => $duration,
                    ];
                }

                $endCursor = $endCursor->addMinutes($step);
            }

            $startCursor = $startCursor->addMinutes($step);
        }

        return $slots;
    }
}
