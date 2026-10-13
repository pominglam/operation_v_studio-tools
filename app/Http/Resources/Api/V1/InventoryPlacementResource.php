<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\InventoryPlacement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @extends JsonResource<InventoryPlacement> */
final class InventoryPlacementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InventoryPlacement $placement */
        $placement = $this->resource;

        return [
            'id' => $placement->uuid,
            'place' => $placement->place,
            'placed_at' => optional($placement->placed_at)?->toDateString(),
            'notes' => $placement->notes,
            'status' => $placement->status,
            'closed_at' => optional($placement->closed_at)->toISOString(),
            'counts' => [
                'lines' => (int) ($placement->lines_count ?? 0),
                'units' => (int) ($placement->units_count ?? 0),
            ],
            'lines' => InventoryPlacementLineResource::collection($this->whenLoaded('lines')),
            'applications' => InventoryPlacementApplicationResource::collection(
                $this->whenLoaded('applications'),
            ),
            'created_at' => optional($placement->created_at)->toISOString(),
            'updated_at' => optional($placement->updated_at)->toISOString(),
        ];
    }
}
