<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Support\EventRsvp\EventRsvpBlockGrid;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class EventRsvpCapacityService
{
    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
    ) {}

    public function canAccommodate(
        EventRsvpOpening $opening,
        int $partySize,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?EventRsvpReservation $ignore = null,
    ): bool {
        $usage = $this->seatUsageTimeline($opening, $ignore);
        $occupancyEnd = $endsAt->copy()->addMinutes($opening->hold_buffer_minutes);
        $blocks = EventRsvpBlockGrid::blocksCoveringRange($startsAt, $occupancyEnd);

        foreach ($blocks as $blockStart) {
            $key = $blockStart->format('Y-m-d H:i:s');
            $used = $usage[$key] ?? 0;
            if ($used + $partySize > $opening->seat_capacity) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, int> block start (Y-m-d H:i:s) => seats used
     */
    public function seatUsageTimeline(EventRsvpOpening $opening, ?EventRsvpReservation $ignore = null): array
    {
        /** @var Collection<int, EventRsvpReservation> $rows */
        $rows = $this->reservations->listConfirmedForOpening($opening);
        $timeline = [];

        foreach ($rows as $reservation) {
            if ($ignore !== null && $reservation->id === $ignore->id) {
                continue;
            }

            $occupancyEnd = $reservation->ends_at->copy()->addMinutes($opening->hold_buffer_minutes);
            $blocks = EventRsvpBlockGrid::blocksCoveringRange($reservation->starts_at, $occupancyEnd);
            foreach ($blocks as $blockStart) {
                $key = $blockStart->format('Y-m-d H:i:s');
                $timeline[$key] = ($timeline[$key] ?? 0) + $reservation->party_size;
            }
        }

        return $timeline;
    }
}
