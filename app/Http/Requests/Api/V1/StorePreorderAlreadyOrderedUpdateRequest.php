<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StorePreorderAlreadyOrderedUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('already_ordered_qty');
        if ($raw === '' || $raw === null) {
            $this->merge(['already_ordered_qty' => 0]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'already_ordered_qty' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
