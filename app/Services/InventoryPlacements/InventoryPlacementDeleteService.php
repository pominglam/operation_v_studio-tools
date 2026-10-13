<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\Models\Product;
use App\Support\Products\ProductHoldQty;
use Illuminate\Support\Facades\DB;

final class InventoryPlacementDeleteService
{
    public function __construct(
        private readonly InventoryPlacementRepository $placements,
    ) {}

    public function delete(string $uuid): void
    {
        DB::transaction(function () use ($uuid): void {
            $placement = $this->placements->findByUuidOrFail($uuid);
            $placement->loadMissing('lines');

            foreach ($placement->lines as $line) {
                $qty = max(0, (int) $line->quantity);
                if ($qty > 0) {
                    $this->reduceHold((int) $line->product_id, $qty);
                }
            }

            $this->placements->delete($placement);
        });
    }

    private function reduceHold(int $productId, int $qty): void
    {
        /** @var Product $product */
        $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $current = ProductHoldQty::normalized($product->hold_qty);
        $next = max(0, $current - $qty);
        $product->hold_qty = $next;
        $product->save();
    }
}
