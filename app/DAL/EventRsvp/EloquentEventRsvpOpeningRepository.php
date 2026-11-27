<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Support\EventRsvp\EventRsvpClock;
use Illuminate\Support\Collection;

final class EloquentEventRsvpOpeningRepository implements EventRsvpOpeningRepository
{
    /** @return Collection<int, EventRsvpOpening> */
    public function listAll(): Collection
    {
        $confirmed = static function ($query): void {
            $query->where('status', EventRsvpReservation::STATUS_CONFIRMED);
        };

        return EventRsvpOpening::query()
            ->withCount([
                'reservations as confirmed_reservations_count' => $confirmed,
            ])
            ->withSum([
                'reservations as confirmed_seats_reserved' => $confirmed,
            ], 'party_size')
            ->orderBy('event_date')
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Storefront day picker: beta/public openings after today (Montreal).
     * Includes Accepting=Off rows so the theme can show them disabled.
     * Event day and earlier are hidden (event is over starting that calendar day).
     *
     * @return Collection<int, EventRsvpOpening>
     */
    public function listBookableForStorefront(): Collection
    {
        $today = EventRsvpClock::now()->toDateString();

        return EventRsvpOpening::query()
            ->whereIn('booking_mode', [EventRsvpOpening::MODE_BETA, EventRsvpOpening::MODE_PUBLIC])
            ->whereDate('event_date', '>', $today)
            ->orderBy('event_date')
            ->orderBy('starts_at')
            ->get();
    }

    public function findByUuidOrFail(string $uuid): EventRsvpOpening
    {
        return EventRsvpOpening::query()->where('uuid', $uuid)->firstOrFail();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpOpening
    {
        return EventRsvpOpening::query()->create($attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpOpening $opening, array $attributes): EventRsvpOpening
    {
        $opening->fill($attributes);
        $opening->save();

        return $opening->fresh() ?? $opening;
    }

    public function delete(EventRsvpOpening $opening): void
    {
        $opening->delete();
    }
}
