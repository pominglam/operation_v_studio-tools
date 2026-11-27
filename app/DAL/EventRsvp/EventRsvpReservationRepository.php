<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use Illuminate\Support\Collection;

interface EventRsvpReservationRepository
{
    /** @return Collection<int, EventRsvpReservation> */
    public function listConfirmedForOpening(EventRsvpOpening $opening): Collection;

    /** @return Collection<int, EventRsvpReservation> */
    public function listForOpening(EventRsvpOpening $opening): Collection;

    /** @return Collection<int, EventRsvpReservation> */
    public function listConfirmedForCustomer(string $shopifyCustomerGid): Collection;

    public function countConfirmedForCustomerOnOpening(EventRsvpOpening $opening, string $shopifyCustomerGid): int;

    public function findByUuidOrFail(string $uuid): EventRsvpReservation;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpReservation;

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpReservation $reservation, array $attributes): EventRsvpReservation;
}
