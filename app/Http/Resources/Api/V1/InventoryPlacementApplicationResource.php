<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\InventoryPlacementApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @extends JsonResource<InventoryPlacementApplication> */
final class InventoryPlacementApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InventoryPlacementApplication $application */
        $application = $this->resource;
        $check = $application->relationLoaded('inventoryCheck') ? $application->inventoryCheck : null;

        return [
            'id' => $application->uuid,
            'mode' => $application->mode,
            'inventory_check_id' => $check?->uuid,
            'inventory_check_notes' => $check?->notes,
            'synced_to_shopify' => (bool) $application->synced_to_shopify,
            'result' => $application->result_json,
            'created_at' => optional($application->created_at)->toISOString(),
        ];
    }
}
