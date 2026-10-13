<?php

declare(strict_types=1);

namespace App\Contracts\Inventory;

interface InventorySkuShopifySyncContract
{
    /**
     * @param  list<string>  $skus
     * @return array{skus: list<string>, refreshed: int, pull: array{matched:int, updated:int, skipped:int}}
     */
    public function pullSkus(array $skus, ?string $progressToken = null): array;

    /**
     * @param  list<string>  $skus
     * @return array{pushed:int, failed:int, missing_mirror:int, errors: list<array{sku?: string, inventory_item_gid?: string, message: string}>}
     */
    public function pushSkus(array $skus, ?string $progressToken = null): array;
}
