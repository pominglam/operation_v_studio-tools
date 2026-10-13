<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

final class ProductSiteHoldQueryService
{
    /**
     * @param  iterable<int, Product>  $products
     */
    public function attach(iterable $products): void
    {
        $byId = [];
        foreach ($products as $product) {
            $byId[(int) $product->id] = $product;
            $product->loadedSiteHolds = [];
        }
        if ($byId === []) {
            return;
        }

        $rows = DB::table('inventory_placement_lines as lines')
            ->join('inventory_placements as placements', 'placements.id', '=', 'lines.inventory_placement_id')
            ->join('inventory_sites as sites', 'sites.id', '=', 'placements.inventory_site_id')
            ->whereIn('lines.product_id', array_keys($byId))
            ->where('lines.quantity', '>', 0)
            ->groupBy('lines.product_id', 'sites.id', 'sites.uuid', 'sites.name')
            ->orderBy('sites.name')
            ->selectRaw('lines.product_id, sites.uuid as site_id, sites.name as site_name, SUM(lines.quantity) as qty')
            ->get();

        foreach ($rows as $row) {
            $product = $byId[(int) $row->product_id] ?? null;
            if ($product === null) {
                continue;
            }
            $holds = $product->loadedSiteHolds;
            $holds[] = [
                'id' => (string) $row->site_id,
                'name' => (string) $row->site_name,
                'qty' => (int) $row->qty,
            ];
            $product->loadedSiteHolds = $holds;
        }
    }

    public function siteQtyForProductId(int $productId): int
    {
        return (int) DB::table('inventory_placement_lines as lines')
            ->join('inventory_placements as placements', 'placements.id', '=', 'lines.inventory_placement_id')
            ->where('lines.product_id', '=', $productId)
            ->where('lines.quantity', '>', 0)
            ->sum('lines.quantity');
    }
}
