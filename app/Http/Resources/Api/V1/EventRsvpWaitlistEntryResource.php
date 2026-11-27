<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EventRsvpWaitlistEntry;
use App\Support\EventRsvp\EventRsvpClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EventRsvpWaitlistEntry */
final class EventRsvpWaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tz = EventRsvpClock::timezone();

        return [
            'id' => $this->uuid,
            'opening_id' => $this->opening?->uuid,
            'customer_email' => $this->customer_email,
            'customer_display_name' => $this->customer_display_name,
            'party_size' => $this->party_size,
            'preferred_starts_at' => $this->preferred_starts_at?->timezone($tz)->toIso8601String(),
            'preferred_ends_at' => $this->preferred_ends_at?->timezone($tz)->toIso8601String(),
            'customer_notes' => $this->customer_notes,
            'status' => $this->status,
            'approved_reservation_id' => $this->approvedReservation?->uuid,
            'reviewed_at' => $this->reviewed_at?->timezone($tz)->toIso8601String(),
            'reviewed_by' => $this->reviewed_by,
        ];
    }
}
