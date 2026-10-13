<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\DAL\InventorySites\InventorySiteRepository;
use App\Models\InventoryPlacement;
use App\Services\InventoryPlacements\InventoryPlacementApplyScanService;
use App\Services\InventoryPlacements\InventoryPlacementSyncShopifyService;
use Carbon\CarbonImmutable;

final class InventorySiteStockService
{
    public function __construct(
        private readonly InventorySiteRepository $sites,
        private readonly InventoryPlacementRepository $placements,
        private readonly InventoryPlacementApplyScanService $applyScan,
        private readonly InventoryPlacementSyncShopifyService $shopifySync,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function applyScan(
        string $siteUuid,
        string $inventoryCheckUuid,
        string $mode,
        bool $syncShopify,
        ?string $progressToken = null,
    ): array {
        $placement = $this->openPlacementForSite($siteUuid);
        $result = $this->applyScan->apply(
            placementUuid: (string) $placement->uuid,
            inventoryCheckUuid: $inventoryCheckUuid,
            mode: $mode,
            syncShopify: $syncShopify,
            progressToken: $progressToken,
        );
        $result['site'] = $this->sites->findByUuidOrFail($siteUuid);
        unset($result['placement']);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function syncShopify(string $siteUuid, ?string $progressToken = null): array
    {
        $site = $this->sites->findByUuidOrFail($siteUuid);
        $skus = [];
        foreach ($site->placements as $placement) {
            foreach ($placement->lines as $line) {
                if ((int) $line->quantity > 0) {
                    $skus[] = (string) $line->sku;
                }
            }
        }
        $skus = array_values(array_unique($skus));

        $sync = $skus === []
            ? ['skus' => [], 'pushed' => 0, 'failed' => 0, 'missing_mirror' => 0, 'errors' => []]
            : $this->shopifySync->syncSkus($skus, $progressToken);

        return [
            'site' => $this->sites->findByUuidOrFail($siteUuid),
            'sync' => $sync,
        ];
    }

    public function openPlacementForSite(string $siteUuid): InventoryPlacement
    {
        $site = $this->sites->findByUuidOrFail($siteUuid);
        $open = $this->placements->findOpenBySiteId((int) $site->id);
        if ($open !== null) {
            return $open;
        }

        $placement = new InventoryPlacement([
            'inventory_site_id' => (int) $site->id,
            'place' => $site->name,
            'placed_at' => CarbonImmutable::now()->startOfDay(),
            'notes' => $site->notes,
            'status' => InventoryPlacement::STATUS_OPEN,
        ]);

        return $this->placements->create($placement);
    }
}
