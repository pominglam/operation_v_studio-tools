<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\InventoryPlacementLine;
use App\Support\Products\ProductHoldQty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @extends JsonResource<InventoryPlacementLine> */
final class InventoryPlacementLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InventoryPlacementLine $line */
        $line = $this->resource;
        $product = $line->relationLoaded('product') ? $line->product : null;

        return [
            'id' => $line->uuid,
            'sku' => $line->sku,
            'product_id' => $product?->uuid,
            'product_name' => $line->product_name,
            'quantity' => (int) $line->quantity,
            'available_qty' => $product !== null ? max(0, (int) ($product->available_qty ?? 0)) : null,
            'hold_qty' => $product !== null ? ProductHoldQty::normalized($product->hold_qty) : null,
            'sellable_qty' => $product !== null ? ProductHoldQty::sellableForProduct($product) : null,
        ];
    }
}
