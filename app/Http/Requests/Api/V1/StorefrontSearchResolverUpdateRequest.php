<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorefrontSearchResolverUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'active_mode' => [
                'required',
                'string',
                Rule::in(array_map(static fn (StorefrontSearchResolverMode $m): string => $m->value, StorefrontSearchResolverMode::cases())),
            ],
        ];
    }
}
