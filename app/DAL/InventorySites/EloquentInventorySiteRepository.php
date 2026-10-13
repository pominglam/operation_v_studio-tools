<?php

declare(strict_types=1);

namespace App\DAL\InventorySites;

use App\Models\InventoryPlacementLine;
use App\Models\InventorySite;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class EloquentInventorySiteRepository implements InventorySiteRepository
{
    public function create(InventorySite $site): InventorySite
    {
        $site->save();

        return $site;
    }

    public function save(InventorySite $site): InventorySite
    {
        $site->save();

        return $site;
    }

    public function delete(InventorySite $site): void
    {
        $site->delete();
    }

    public function paginate(int $perPage): LengthAwarePaginator
    {
        $lineSub = InventoryPlacementLine::query()
            ->selectRaw('inventory_placements.inventory_site_id as site_id')
            ->selectRaw('COUNT(DISTINCT CASE WHEN inventory_placement_lines.quantity > 0 THEN inventory_placement_lines.id END) as lines_count')
            ->selectRaw('COALESCE(SUM(inventory_placement_lines.quantity), 0) as units_count')
            ->join('inventory_placements', 'inventory_placements.id', '=', 'inventory_placement_lines.inventory_placement_id')
            ->groupBy('inventory_placements.inventory_site_id');

        return InventorySite::query()
            ->leftJoinSub($lineSub, 'site_line_counts', function ($join): void {
                $join->on('site_line_counts.site_id', '=', 'inventory_sites.id');
            })
            ->addSelect([
                'inventory_sites.*',
                'site_line_counts.lines_count',
                'site_line_counts.units_count',
            ])
            ->orderBy('inventory_sites.name')
            ->orderBy('inventory_sites.id')
            ->paginate(perPage: $perPage);
    }

    public function findByUuidOrFail(string $uuid): InventorySite
    {
        /** @var InventorySite|null $site */
        $site = InventorySite::query()
            ->with([
                'placements' => fn ($q) => $q->orderByDesc('id'),
                'placements.lines' => fn ($q) => $q->orderBy('sku'),
                'placements.lines.product',
                'placements.applications' => fn ($q) => $q->orderByDesc('id'),
                'placements.applications.inventoryCheck',
            ])
            ->where('uuid', '=', $uuid)
            ->first();

        if ($site === null) {
            throw (new ModelNotFoundException)->setModel(InventorySite::class, [$uuid]);
        }

        $units = 0;
        $lines = 0;
        foreach ($site->placements as $placement) {
            foreach ($placement->lines as $line) {
                $qty = (int) $line->quantity;
                if ($qty > 0) {
                    $lines++;
                    $units += $qty;
                }
            }
        }
        $site->setAttribute('lines_count', $lines);
        $site->setAttribute('units_count', $units);

        return $site;
    }
}
