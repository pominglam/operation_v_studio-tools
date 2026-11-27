<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\Models\EventRsvpSetting;

final class EventRsvpSettingsService
{
    public function getOrCreate(): EventRsvpSetting
    {
        $row = EventRsvpSetting::query()->first();
        if ($row !== null) {
            return $row;
        }

        $defaults = config('event_rsvp.defaults');

        return EventRsvpSetting::query()->create([
            'default_seat_capacity' => (int) ($defaults['seat_capacity'] ?? 40),
            'default_hold_buffer_minutes' => (int) ($defaults['hold_buffer_minutes'] ?? 15),
            'default_max_party_size' => (int) ($defaults['max_party_size'] ?? 4),
            'default_max_duration_minutes' => $defaults['max_duration_minutes'] ?? null,
            'default_max_reservations_per_customer' => $defaults['max_reservations_per_customer'] ?? null,
            'storefront_page_slug' => (string) config('event_rsvp.storefront.page_slug', 'reserve-your-seats'),
            'waitlist_admin_emails' => config('event_rsvp.waitlist.admin_notify_emails'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(array $payload): EventRsvpSetting
    {
        $settings = $this->getOrCreate();
        $settings->fill($payload);
        $settings->save();

        return $settings->fresh() ?? $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultsForNewOpening(): array
    {
        $settings = $this->getOrCreate();

        return [
            'seat_capacity' => $settings->default_seat_capacity,
            'hold_buffer_minutes' => $settings->default_hold_buffer_minutes,
            'max_party_size' => $settings->default_max_party_size,
            'max_duration_minutes' => $settings->default_max_duration_minutes,
            'max_reservations_per_customer' => $settings->default_max_reservations_per_customer,
        ];
    }
}
