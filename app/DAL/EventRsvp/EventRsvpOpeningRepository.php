<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use Illuminate\Support\Collection;

interface EventRsvpOpeningRepository
{
    /** @return Collection<int, EventRsvpOpening> */
    public function listAll(): Collection;

    /** @return Collection<int, EventRsvpOpening> */
    public function listBookableForStorefront(): Collection;

    public function findByUuidOrFail(string $uuid): EventRsvpOpening;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpOpening;

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpOpening $opening, array $attributes): EventRsvpOpening;

    public function delete(EventRsvpOpening $opening): void;
}
