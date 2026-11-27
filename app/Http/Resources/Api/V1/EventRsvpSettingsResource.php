<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EventRsvpSetting;
use App\Support\EventRsvp\EventRsvpClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EventRsvpSetting */
final class EventRsvpSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'default_seat_capacity' => $this->default_seat_capacity,
            'default_hold_buffer_minutes' => $this->default_hold_buffer_minutes,
            'default_max_party_size' => $this->default_max_party_size,
            'default_max_duration_minutes' => $this->default_max_duration_minutes,
            'default_max_reservations_per_customer' => $this->default_max_reservations_per_customer,
            'storefront_page_slug' => $this->storefront_page_slug,
            'waitlist_admin_emails' => $this->waitlist_admin_emails ?? [],
            'timezone' => EventRsvpClock::timezone(),
        ];
    }
}
