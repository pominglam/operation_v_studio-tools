<?php

declare(strict_types=1);

namespace App\DAL\EventRsvp;

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use Illuminate\Support\Collection;

final class EloquentEventRsvpReservationRepository implements EventRsvpReservationRepository
{
    /** @return Collection<int, EventRsvpReservation> */
    public function listConfirmedForOpening(EventRsvpOpening $opening): Collection
    {
        return EventRsvpReservation::query()
            ->where('event_rsvp_opening_id', $opening->id)
            ->where('status', EventRsvpReservation::STATUS_CONFIRMED)
            ->orderBy('starts_at')
            ->get();
    }

    /** @return Collection<int, EventRsvpReservation> */
    public function listForOpening(EventRsvpOpening $opening): Collection
    {
        return EventRsvpReservation::query()
            ->where('event_rsvp_opening_id', $opening->id)
            ->orderBy('starts_at')
            ->get();
    }

    /** @return Collection<int, EventRsvpReservation> */
    public function listConfirmedForCustomer(string $shopifyCustomerGid): Collection
    {
        return EventRsvpReservation::query()
            ->where('shopify_customer_gid', $shopifyCustomerGid)
            ->where('status', EventRsvpReservation::STATUS_CONFIRMED)
            ->orderBy('starts_at')
            ->get();
    }

    public function countConfirmedForCustomerOnOpening(EventRsvpOpening $opening, string $shopifyCustomerGid): int
    {
        return EventRsvpReservation::query()
            ->where('event_rsvp_opening_id', $opening->id)
            ->where('shopify_customer_gid', $shopifyCustomerGid)
            ->where('status', EventRsvpReservation::STATUS_CONFIRMED)
            ->count();
    }

    public function findByUuidOrFail(string $uuid): EventRsvpReservation
    {
        return EventRsvpReservation::query()->where('uuid', $uuid)->firstOrFail();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): EventRsvpReservation
    {
        return EventRsvpReservation::query()->create($attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function update(EventRsvpReservation $reservation, array $attributes): EventRsvpReservation
    {
        $reservation->fill($attributes);
        $reservation->save();

        return $reservation->fresh() ?? $reservation;
    }
}
