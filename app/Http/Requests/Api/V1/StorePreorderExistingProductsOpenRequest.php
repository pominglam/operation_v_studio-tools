<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StorePreorderExistingProductsOpenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_uuids' => ['required', 'array', 'min:1', 'max:100'],
            'product_uuids.*' => ['required', 'uuid', 'distinct'],
            'deposit_percent' => ['required', 'numeric', 'min:1', 'max:100'],
            'cap_qty' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'window_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'eta_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
