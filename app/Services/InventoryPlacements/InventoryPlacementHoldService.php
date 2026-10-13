<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\Models\Product;
use App\Services\InventoryPlacements\Exceptions\InventoryPlacementException;
use App\Support\Products\ProductHoldQty;

final class InventoryPlacementHoldService
{
    public function increase(int $productId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        /** @var Product $product */
        $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $available = max(0, (int) ($product->available_qty ?? 0));
        $current = ProductHoldQty::normalized($product->hold_qty);
        $next = $current + $qty;
        if ($next > $available) {
            throw new InventoryPlacementException(sprintf(
                'SKU %s: hold would become %d but available is only %d.',
                (string) $product->sku,
                $next,
                $available,
            ));
        }

        $product->hold_qty = $next;
        $product->save();
    }

    public function decrease(int $productId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        /** @var Product $product */
        $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $current = ProductHoldQty::normalized($product->hold_qty);
        $product->hold_qty = max(0, $current - $qty);
        $product->save();
    }
}
