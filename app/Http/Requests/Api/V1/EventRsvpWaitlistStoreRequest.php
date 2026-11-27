<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class EventRsvpWaitlistStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'party_size' => ['required', 'integer', 'min:1', 'max:20'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_display_name' => ['nullable', 'string', 'max:255'],
            'preferred_starts_at' => ['nullable', 'date'],
            'preferred_ends_at' => ['nullable', 'date', 'after:preferred_starts_at'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
