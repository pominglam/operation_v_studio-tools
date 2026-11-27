<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class InventoryCheckApplyRequest extends FormRequest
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
            'line_item_ids' => ['sometimes', 'array'],
            'line_item_ids.*' => ['integer', 'min:1'],
            'apply_quantity' => ['sometimes', 'boolean'],
            'apply_name' => ['sometimes', 'boolean'],
            'apply_quantity_mode' => ['sometimes', 'string', 'in:overwrite,increment,reconcile'],
            'zero_product_ids' => ['sometimes', 'array'],
            'zero_product_ids.*' => ['uuid'],
            'pull_shopify' => ['sometimes', 'boolean'],
            'push_shopify' => ['sometimes', 'boolean'],
            'progress_token' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
