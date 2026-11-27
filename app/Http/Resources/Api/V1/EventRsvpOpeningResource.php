<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EventRsvpOpening;
use App\Support\EventRsvp\EventRsvpClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EventRsvpOpening */
final class EventRsvpOpeningResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tz = EventRsvpClock::timezone();

        return [
            'id' => $this->uuid,
            'store_event_id' => $this->store_event_id,
            'title' => $this->title,
            'event_date' => $this->event_date?->toDateString(),
            'starts_at' => $this->starts_at?->timezone($tz)->toIso8601String(),
            'ends_at' => $this->ends_at?->timezone($tz)->toIso8601String(),
            'seat_capacity' => $this->seat_capacity,
            'walk_in_seats' => $this->walk_in_seats,
            'hold_buffer_minutes' => $this->hold_buffer_minutes,
            'max_party_size' => $this->max_party_size,
            'max_duration_minutes' => $this->max_duration_minutes,
            'max_reservations_per_customer' => $this->max_reservations_per_customer,
            'booking_mode' => $this->booking_mode,
            'accept_new_bookings' => (bool) $this->accept_new_bookings,
            'staff_notes' => $this->staff_notes,
            'changes_locked' => EventRsvpClock::changesLockedForEventDate($this->event_date),
            'confirmed_reservations_count' => (int) ($this->confirmed_reservations_count ?? 0),
            'confirmed_seats_reserved' => (int) ($this->confirmed_seats_reserved ?? 0),
            'timezone' => $tz,
        ];
    }
}
