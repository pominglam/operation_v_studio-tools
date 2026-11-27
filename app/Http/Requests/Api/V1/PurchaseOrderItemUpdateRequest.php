<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PurchaseOrderItemUpdateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'qty_ordered' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'qty_shipped' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'qty_received' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'qty_damaged' => ['sometimes', 'integer', 'min:0'],
            'shipment_method' => ['sometimes', 'nullable', Rule::in(['air', 'sea'])],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function after(): array
    {
        return [
            function (\Illuminate\Validation\Validator $validator): void {
                if (
                    ! $this->has('unit_cost')
                    && ! $this->has('qty_ordered')
                    && ! $this->has('qty_shipped')
                    && ! $this->has('qty_received')
                    && ! $this->has('qty_damaged')
                    && ! $this->has('shipment_method')
                ) {
                    $validator->errors()->add('unit_cost', 'Provide unit_cost, qty_ordered, qty_shipped, qty_received, qty_damaged, or shipment_method.');
                }
            },
        ];
    }
}
