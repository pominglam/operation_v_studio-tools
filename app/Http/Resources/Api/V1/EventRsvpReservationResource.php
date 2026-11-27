<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EventRsvpReservation;
use App\Support\EventRsvp\EventRsvpClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EventRsvpReservation */
final class EventRsvpReservationResource extends JsonResource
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
            'opening_title' => $this->opening?->title,
            'event_date' => $this->opening?->event_date?->toDateString(),
            'opening_ends_at' => $this->opening?->ends_at?->timezone($tz)->toIso8601String(),
            'shopify_customer_gid' => $this->shopify_customer_gid,
            'customer_email' => $this->loadedCustomerEmail ?? $this->customer_email,
            'customer_display_name' => $this->loadedCustomerDisplayName ?? $this->customer_display_name,
            'party_size' => $this->party_size,
            'starts_at' => $this->starts_at?->timezone($tz)->toIso8601String(),
            'ends_at' => $this->ends_at?->timezone($tz)->toIso8601String(),
            'status' => $this->status,
            'created_at' => $this->created_at?->timezone($tz)->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->timezone($tz)->toIso8601String(),
            'agreement_accepted' => (bool) $this->agreement_accepted,
            'agreement_accepted_at' => $this->agreement_accepted_at?->clone()->utc()->toIso8601String(),
            'agreement_version' => $this->agreement_version,
            'staff_notes' => $this->staff_notes,
            'timezone' => $tz,
        ];
    }
}
