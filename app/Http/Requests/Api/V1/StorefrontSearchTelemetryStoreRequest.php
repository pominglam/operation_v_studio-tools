<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StorefrontSearchTelemetryStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxEvents = (int) config('storefront_search.telemetry.max_events_per_request', 10);

        return [
            'events' => ['required', 'array', 'min:1', 'max:'.$maxEvents],
            'events.*.event_uuid' => ['required', 'uuid'],
            'events.*.session_uuid' => ['required', 'uuid'],
            'events.*.event_type' => ['required', 'string', 'in:submit,results,click'],
            'events.*.raw_query' => ['required', 'string', 'max:512'],
            'events.*.shopify_q' => ['nullable', 'string', 'max:512'],
            'events.*.results_count' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'events.*.resolver_strategy' => ['nullable', 'string', 'max:64'],
            'events.*.resolver_payload' => ['nullable', 'array'],
            'events.*.destination_path' => ['nullable', 'string', 'max:512'],
            'events.*.product_handle' => ['nullable', 'string', 'max:255'],
            'events.*.click_position' => ['nullable', 'integer', 'min:0', 'max:500'],
            'events.*.source' => ['nullable', 'string', 'max:64'],
        ];
    }
}
