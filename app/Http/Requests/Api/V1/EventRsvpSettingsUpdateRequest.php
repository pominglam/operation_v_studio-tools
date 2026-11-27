<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class EventRsvpSettingsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'default_seat_capacity' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'default_hold_buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'default_max_party_size' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'default_max_duration_minutes' => ['nullable', 'integer', 'min:30', 'max:1440'],
            'default_max_reservations_per_customer' => ['nullable', 'integer', 'min:1', 'max:100'],
            'storefront_page_slug' => ['sometimes', 'string', 'max:120'],
            'waitlist_admin_emails' => ['sometimes', 'array'],
            'waitlist_admin_emails.*' => ['email', 'max:255'],
        ];
    }
}
