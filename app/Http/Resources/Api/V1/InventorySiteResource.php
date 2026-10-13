<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\InventoryPlacementLine;
use App\Models\InventorySite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @extends JsonResource<InventorySite> */
final class InventorySiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InventorySite $site */
        $site = $this->resource;
        $lines = [];
        $applications = [];
        if ($site->relationLoaded('placements')) {
            foreach ($site->placements as $placement) {
                if ($placement->relationLoaded('lines')) {
                    foreach ($placement->lines as $line) {
                        if ((int) $line->quantity > 0) {
                            $lines[] = $line;
                        }
                    }
                }
                if ($placement->relationLoaded('applications')) {
                    foreach ($placement->applications as $application) {
                        $applications[] = $application;
                    }
                }
            }
        }
        $lines = $this->mergeLinesByProduct($lines);
        usort(
            $lines,
            static fn (InventoryPlacementLine $a, InventoryPlacementLine $b): int => strcmp((string) $a->sku, (string) $b->sku),
        );
        usort(
            $applications,
            static fn ($a, $b): int => $b->id <=> $a->id,
        );

        return [
            'id' => $site->uuid,
            'name' => $site->name,
            'notes' => $site->notes,
            'counts' => [
                'lines' => (int) ($site->lines_count ?? count($lines)),
                'units' => (int) ($site->units_count ?? 0),
            ],
            'lines' => InventoryPlacementLineResource::collection($lines),
            'applications' => InventoryPlacementApplicationResource::collection($applications),
            'created_at' => optional($site->created_at)->toISOString(),
            'updated_at' => optional($site->updated_at)->toISOString(),
        ];
    }

    /**
     * @param  list<InventoryPlacementLine>  $lines
     * @return list<InventoryPlacementLine>
     */
    private function mergeLinesByProduct(array $lines): array
    {
        $merged = [];
        foreach ($lines as $line) {
            $key = (string) $line->product_id;
            if ($key === '') {
                $merged[] = $line;

                continue;
            }
            if (! isset($merged[$key])) {
                $merged[$key] = $line;

                continue;
            }
            $existing = $merged[$key];
            $existing->setAttribute('quantity', (int) $existing->quantity + (int) $line->quantity);
        }

        return array_values($merged);
    }
}
