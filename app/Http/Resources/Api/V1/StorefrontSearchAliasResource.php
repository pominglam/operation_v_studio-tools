<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\StorefrontSearchAlias;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StorefrontSearchAlias */
final class StorefrontSearchAliasResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'alias' => $this->alias,
            'canonical_query' => $this->canonical_query,
            'destination_type' => $this->destination_type,
            'destination_value' => $this->destination_value,
            'destination_path' => $this->destination_type === StorefrontSearchAliasCollectionHandle::DESTINATION_TYPE_COLLECTION
                && is_string($this->destination_value)
                && $this->destination_value !== ''
                ? StorefrontSearchAliasCollectionHandle::collectionPath($this->destination_value)
                : null,
            'enabled' => $this->enabled,
            'notes' => $this->notes,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
