<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpWaitlistEntry;
use Illuminate\Support\Collection;

interface EventRsvpWaitlistRepository
{
    /** @return Collection<int, EventRsvpWaitlistEntry> */
    public function listForOpening(EventRsvpOpening $opening): Collection;

    public function findByUuidOrFail(string $uuid): EventRsvpWaitlistEntry;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpWaitlistEntry;

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpWaitlistEntry $entry, array $attributes): EventRsvpWaitlistEntry;
}
