<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\DAL\InventorySites\InventorySiteRepository;
use App\Services\InventoryPlacements\InventoryPlacementDeleteService;
use Illuminate\Support\Facades\DB;

final class InventorySiteDeleteService
{
    public function __construct(
        private readonly InventorySiteRepository $sites,
        private readonly InventoryPlacementDeleteService $deletePlacement,
    ) {}

    public function delete(string $uuid): void
    {
        DB::transaction(function () use ($uuid): void {
            $site = $this->sites->findByUuidOrFail($uuid);
            foreach ($site->placements as $placement) {
                $this->deletePlacement->delete((string) $placement->uuid);
            }
            $this->sites->delete($site);
        });
    }
}
