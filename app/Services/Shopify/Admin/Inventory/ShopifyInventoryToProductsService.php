<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Inventory;

use App\Models\Product;
use App\Models\Shopify\ShopifyInventoryLevel;
use App\Services\Shopify\Admin\Sync\ShopifyErpSyncCoordinator;
use App\Support\Products\ProductHoldQty;
use Illuminate\Support\Facades\DB;

final class ShopifyInventoryToProductsService
{
    public function __construct(
        private readonly ShopifyErpSyncCoordinator $coordinator,
    ) {}

    /**
     * @return array{matched:int, updated:int, skipped:int}
     */
    public function pullToAvailableQty(bool $syncLevelsFirst = true): array
    {
        if ($syncLevelsFirst) {
            $this->coordinator->sync('products');
            $this->coordinator->sync('inventory_levels');
        }

        return $this->applyQtyBySku($this->aggregateAvailableBySku());
    }

    /**
     * @param  list<string>  $skus
     * @return array{matched:int, updated:int, skipped:int}
     */
    public function pullSkusToAvailableQty(array $skus, bool $syncLevelsFirst = false): array
    {
        $normalized = [];
        foreach ($skus as $sku) {
            $trimmed = strtoupper(trim($sku));
            if ($trimmed !== '') {
                $normalized[$trimmed] = $trimmed;
            }
        }
        $skuList = array_values($normalized);
        if ($skuList === []) {
            return ['matched' => 0, 'updated' => 0, 'skipped' => 0];
        }

        if ($syncLevelsFirst) {
            $this->coordinator->sync('products');
            $this->coordinator->sync('inventory_levels');
        }

        $qtyBySku = $this->aggregateAvailableBySku($skuList);
        foreach ($skuList as $sku) {
            if (! array_key_exists($sku, $qtyBySku)) {
                $qtyBySku[$sku] = 0;
            }
        }

        return $this->applyQtyBySku($qtyBySku);
    }

    /**
     * @param  array<string, int>  $qtyBySku
     * @return array{matched:int, updated:int, skipped:int}
     */
    private function applyQtyBySku(array $qtyBySku): array
    {
        $matched = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($qtyBySku, &$matched, &$updated, &$skipped): void {
            foreach ($qtyBySku as $sku => $qty) {
                /** @var Product|null $product */
                $product = Product::query()->where('sku', $sku)->first();
                if ($product === null) {
                    $skipped++;

                    continue;
                }
                $matched++;
                $shopifyQty = max(0, (int) $qty);
                $normalizedQty = ProductHoldQty::erpAvailableFromShopifyQty(
                    $shopifyQty,
                    $product->hold_qty,
                );
                if ((int) ($product->available_qty ?? 0) !== $normalizedQty) {
                    $product->available_qty = $normalizedQty;
                    $product->save();
                    $updated++;
                }
            }
        });

        return compact('matched', 'updated', 'skipped');
    }

    /**
     * @param  list<string>|null  $onlySkus
     * @return array<string, int>
     */
    private function aggregateAvailableBySku(?array $onlySkus = null): array
    {
        $variants = DB::table('shopify_product_variants as v')
            ->join('shopify_products as p', 'p.gid', '=', 'v.product_gid')
            ->where('p.status', '=', 'ACTIVE')
            ->whereNotNull('v.inventory_item_gid')
            ->where('v.inventory_item_gid', '!=', '')
            ->whereNotNull('v.sku')
            ->where('v.sku', '!=', '');

        if ($onlySkus !== null) {
            $variants->whereIn('v.sku', $onlySkus);
        }

        /** @var array<string, string> $itemSkus */
        $itemSkus = $variants->pluck('v.sku', 'v.inventory_item_gid')->all();
        if ($itemSkus === []) {
            return [];
        }

        $totals = [];
        ShopifyInventoryLevel::query()
            ->select(['inventory_item_gid', 'quantity_available'])
            ->whereIn('inventory_item_gid', array_keys($itemSkus))
            ->orderBy('inventory_item_gid')
            ->chunk(500, function ($levels) use ($itemSkus, &$totals): void {
                foreach ($levels as $level) {
                    $sku = $itemSkus[$level->inventory_item_gid] ?? null;
                    if (! is_string($sku) || $sku === '') {
                        continue;
                    }
                    $qty = max(0, (int) ($level->quantity_available ?? 0));
                    $totals[$sku] = ($totals[$sku] ?? 0) + $qty;
                }
            });

        return $totals;
    }
}
