<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class PurchaseOrderApplyReceivedToAvailableRequest extends FormRequest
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
            'pull_shopify' => ['sometimes', 'boolean'],
            'push_shopify' => ['sometimes', 'boolean'],
            'progress_token' => ['sometimes', 'nullable', 'uuid'],
            'close_open_store_preorders' => ['sometimes', 'boolean'],
        ];
    }
}
