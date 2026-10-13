<?php

declare(strict_types=1);

namespace App\DAL\InventoryPlacements;

use App\Models\InventoryPlacement;
use App\Models\InventoryPlacementApplication;
use App\Models\InventoryPlacementLine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InventoryPlacementRepository
{
    public function create(InventoryPlacement $placement): InventoryPlacement;

    public function save(InventoryPlacement $placement): InventoryPlacement;

    public function delete(InventoryPlacement $placement): void;

    public function paginate(int $perPage): LengthAwarePaginator;

    public function findByUuidOrFail(string $uuid): InventoryPlacement;

    public function findLineForProduct(int $placementId, int $productId): ?InventoryPlacementLine;

    public function saveLine(InventoryPlacementLine $line): InventoryPlacementLine;

    public function deleteLine(InventoryPlacementLine $line): void;

    public function createApplication(InventoryPlacementApplication $application): InventoryPlacementApplication;

    public function findApplicationByInventoryCheckId(int $inventoryCheckId): ?InventoryPlacementApplication;

    public function findOpenBySiteId(int $siteId): ?InventoryPlacement;
}
