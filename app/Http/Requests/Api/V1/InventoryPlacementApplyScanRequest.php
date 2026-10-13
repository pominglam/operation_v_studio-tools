<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\InventoryPlacementApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InventoryPlacementApplyScanRequest extends FormRequest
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
        return [
            'inventory_check_id' => ['required', 'uuid'],
            'mode' => [
                'required',
                'string',
                Rule::in([
                    InventoryPlacementApplication::MODE_DROP_OFF,
                    InventoryPlacementApplication::MODE_RETURN,
                ]),
            ],
            'sync_shopify' => ['sometimes', 'boolean'],
            'progress_token' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
