<?php

declare(strict_types=1);

namespace App\DAL\InventoryPlacements;

use App\Models\InventoryPlacement;
use App\Models\InventoryPlacementApplication;
use App\Models\InventoryPlacementLine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class EloquentInventoryPlacementRepository implements InventoryPlacementRepository
{
    public function create(InventoryPlacement $placement): InventoryPlacement
    {
        $placement->save();

        return $placement;
    }

    public function save(InventoryPlacement $placement): InventoryPlacement
    {
        $placement->save();

        return $placement;
    }

    public function delete(InventoryPlacement $placement): void
    {
        $placement->delete();
    }

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return InventoryPlacement::query()
            ->withCount([
                'lines as lines_count' => fn ($q) => $q->where('quantity', '>', 0),
            ])
            ->addSelect([
                'units_count' => InventoryPlacementLine::query()
                    ->selectRaw('COALESCE(SUM(quantity), 0)')
                    ->whereColumn('inventory_placement_id', 'inventory_placements.id'),
            ])
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage);
    }

    public function findByUuidOrFail(string $uuid): InventoryPlacement
    {
        /** @var InventoryPlacement|null $placement */
        $placement = InventoryPlacement::query()
            ->with([
                'lines' => fn ($q) => $q->orderBy('sku'),
                'lines.product',
                'applications' => fn ($q) => $q->orderByDesc('id'),
                'applications.inventoryCheck',
            ])
            ->withCount([
                'lines as lines_count' => fn ($q) => $q->where('quantity', '>', 0),
            ])
            ->withSum('lines as units_count', 'quantity')
            ->where('uuid', '=', $uuid)
            ->first();

        if ($placement === null) {
            throw (new ModelNotFoundException)->setModel(InventoryPlacement::class, [$uuid]);
        }

        return $placement;
    }

    public function findLineForProduct(int $placementId, int $productId): ?InventoryPlacementLine
    {
        /** @var InventoryPlacementLine|null $line */
        $line = InventoryPlacementLine::query()
            ->where('inventory_placement_id', '=', $placementId)
            ->where('product_id', '=', $productId)
            ->lockForUpdate()
            ->first();

        return $line;
    }

    public function saveLine(InventoryPlacementLine $line): InventoryPlacementLine
    {
        $line->save();

        return $line;
    }

    public function deleteLine(InventoryPlacementLine $line): void
    {
        $line->delete();
    }

    public function createApplication(InventoryPlacementApplication $application): InventoryPlacementApplication
    {
        $application->save();

        return $application;
    }

    public function findApplicationByInventoryCheckId(int $inventoryCheckId): ?InventoryPlacementApplication
    {
        /** @var InventoryPlacementApplication|null $application */
        $application = InventoryPlacementApplication::query()
            ->where('inventory_check_id', '=', $inventoryCheckId)
            ->first();

        return $application;
    }

    public function findOpenBySiteId(int $siteId): ?InventoryPlacement
    {
        /** @var InventoryPlacement|null $placement */
        $placement = InventoryPlacement::query()
            ->where('inventory_site_id', '=', $siteId)
            ->where('status', '=', InventoryPlacement::STATUS_OPEN)
            ->orderBy('id')
            ->first();

        return $placement;
    }
}
