<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\PlamodStockWatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PlamodStockWatch */
final class PlamodStockWatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'plamod_sku' => $this->plamod_sku,
            'pdp_url' => $this->pdp_url,
            'product_name' => $this->catalogProductName ?? $this->product_name,
            'enabled' => (bool) $this->enabled,
            'last_stock_state' => $this->last_stock_state,
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'notified_at' => $this->notified_at?->toIso8601String(),
        ];
    }
}
