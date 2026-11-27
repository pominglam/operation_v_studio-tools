<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EventRsvpReservationWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'party_size' => ['required', 'integer', 'min:1', 'max:20'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_display_name' => ['nullable', 'string', 'max:255'],
            // Staff ERP only; storefront update path ignores this key.
            'staff_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];

        if ($this->isMethod('post')) {
            $currentVersion = (string) config('event_rsvp.agreement.current_version', 'reservation-v1');
            $rules['agreement_accepted'] = ['required', 'accepted'];
            $rules['agreement_version'] = ['required', 'string', 'max:64', Rule::in([$currentVersion])];
        }

        return $rules;
    }
}
