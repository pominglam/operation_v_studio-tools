<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpWaitlistEntry;
use Illuminate\Support\Collection;

final class EloquentEventRsvpWaitlistRepository implements EventRsvpWaitlistRepository
{
    /** @return Collection<int, EventRsvpWaitlistEntry> */
    public function listForOpening(EventRsvpOpening $opening): Collection
    {
        return EventRsvpWaitlistEntry::query()
            ->where('event_rsvp_opening_id', $opening->id)
            ->orderByDesc('created_at')
            ->get();
    }

    public function findByUuidOrFail(string $uuid): EventRsvpWaitlistEntry
    {
        return EventRsvpWaitlistEntry::query()->where('uuid', $uuid)->firstOrFail();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpWaitlistEntry
    {
        return EventRsvpWaitlistEntry::query()->create($attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpWaitlistEntry $entry, array $attributes): EventRsvpWaitlistEntry
    {
        $entry->fill($attributes);
        $entry->save();

        return $entry->fresh() ?? $entry;
    }
}
