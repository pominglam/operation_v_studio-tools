<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\EventRsvpOpening;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EventRsvpOpeningWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $write = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'store_event_id' => ['nullable', 'integer', 'exists:store_events,id'],
            'title' => [$write, 'string', 'max:255'],
            'event_date' => [$write, 'date'],
            'starts_at' => [$write, 'date'],
            'ends_at' => [$write, 'date', 'after:starts_at'],
            'seat_capacity' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'walk_in_seats' => ['nullable', 'integer', 'min:0', 'max:500'],
            'hold_buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'max_party_size' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'max_duration_minutes' => ['nullable', 'integer', 'min:30', 'max:1440'],
            'max_reservations_per_customer' => ['nullable', 'integer', 'min:1', 'max:100'],
            'booking_mode' => ['sometimes', 'string', Rule::in([
                EventRsvpOpening::MODE_DRAFT,
                EventRsvpOpening::MODE_BETA,
                EventRsvpOpening::MODE_PUBLIC,
                EventRsvpOpening::MODE_CLOSED,
            ])],
            'accept_new_bookings' => ['sometimes', 'boolean'],
            'staff_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
