<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\Contracts\Inventory\InventorySkuShopifySyncContract;
use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\Product;
use App\Services\Shopify\Admin\Inventory\ShopifyInventoryToProductsService;
use App\Services\Shopify\Admin\Sync\ShopifyInventoryLevelSyncRunner;
use App\Services\Shopify\Admin\Sync\ShopifySyncMetrics;
use App\Services\Shopify\Admin\Write\ShopifyInventoryLocationResolver;
use App\Services\Shopify\Admin\Write\ShopifyInventorySetQuantitiesWriter;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;
use App\Support\Products\ProductHoldQty;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class InventoryPlacementSyncShopifyService implements InventorySkuShopifySyncContract
{
    public function __construct(
        private readonly ShopifyInventoryToProductsService $inventoryPull,
        private readonly ShopifyInventorySetQuantitiesWriter $inventoryWriter,
        private readonly ShopifyProductMirrorBySkuResolver $mirrors,
        private readonly ShopifyInventoryLocationResolver $locationResolver,
        private readonly ShopifyInventoryLevelSyncRunner $inventoryLevelSync,
        private readonly ShopifyAdminGraphQlClientInterface $shopify,
    ) {}

    /**
     * @param  list<string>  $skus
     * @return array{
     *   skus: list<string>,
     *   refreshed: int,
     *   pull: array{matched:int, updated:int, skipped:int},
     *   push: array{pushed:int, failed:int, missing_mirror:int, errors: list<array{sku?: string, inventory_item_gid?: string, message: string}>}
     * }
     */
    public function syncSkus(array $skus, ?string $progressToken = null): array
    {
        $normalized = $this->normalizeSkus($skus);
        if ($normalized === []) {
            $this->writeProgress($progressToken, 'Nothing to sync', 1, 1);

            return [
                'skus' => [],
                'refreshed' => 0,
                'pull' => ['matched' => 0, 'updated' => 0, 'skipped' => 0],
                'push' => ['pushed' => 0, 'failed' => 0, 'missing_mirror' => 0, 'errors' => []],
            ];
        }

        $pull = $this->pullSkus($normalized, $progressToken);
        $push = $this->pushSkus($normalized, $progressToken);
        $this->writeProgress($progressToken, 'Done', 1, 1);

        Log::channel('shopify')->info('inventory_placement.sync_shopify', [
            'sku_count' => count($normalized),
            'pull' => $pull['pull'],
            'push' => [
                'pushed' => $push['pushed'],
                'failed' => $push['failed'],
                'missing_mirror' => $push['missing_mirror'],
            ],
        ]);

        return [
            'skus' => $normalized,
            'refreshed' => $pull['refreshed'],
            'pull' => $pull['pull'],
            'push' => $push,
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return array{skus: list<string>, refreshed: int, pull: array{matched:int, updated:int, skipped:int}}
     */
    public function pullSkus(array $skus, ?string $progressToken = null): array
    {
        $normalized = $this->normalizeSkus($skus);
        if ($normalized === []) {
            return [
                'skus' => [],
                'refreshed' => 0,
                'pull' => ['matched' => 0, 'updated' => 0, 'skipped' => 0],
            ];
        }

        $this->writeProgress($progressToken, 'Refreshing Shopify inventory…', 0, 3);
        $refreshed = $this->refreshInventoryLevels($normalized);
        $this->writeProgress($progressToken, 'Pulling Shopify quantities…', 1, 3);
        $pull = $this->inventoryPull->pullSkusToAvailableQty($normalized, syncLevelsFirst: false);
        $this->writeProgress($progressToken, 'Pulled Shopify quantities', 2, 3);

        return [
            'skus' => $normalized,
            'refreshed' => $refreshed,
            'pull' => $pull,
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return array{pushed:int, failed:int, missing_mirror:int, errors: list<array{sku?: string, inventory_item_gid?: string, message: string}>}
     */
    public function pushSkus(array $skus, ?string $progressToken = null): array
    {
        $normalized = $this->normalizeSkus($skus);
        if ($normalized === []) {
            return ['pushed' => 0, 'failed' => 0, 'missing_mirror' => 0, 'errors' => []];
        }

        $this->writeProgress($progressToken, 'Pushing sellable quantities…', 2, 3);
        $locationGid = $this->locationResolver->resolveLocationGid();
        $mirrors = $this->mirrors->resolveMany($normalized);
        $products = Product::query()->whereIn('sku', $normalized)->get()->keyBy(
            static fn (Product $product): string => strtoupper(trim((string) $product->sku)),
        );

        $lines = [];
        $missing = 0;
        $errors = [];
        foreach ($normalized as $sku) {
            $mirror = $mirrors[$sku] ?? $mirrors[strtoupper($sku)] ?? null;
            $itemGid = is_array($mirror) ? trim((string) ($mirror['inventory_item_gid'] ?? '')) : '';
            if ($itemGid === '') {
                $missing++;
                $errors[] = ['sku' => $sku, 'message' => 'No Shopify inventory item for this SKU.'];

                continue;
            }

            /** @var Product|null $product */
            $product = $products->get($sku);
            $quantity = $product !== null ? ProductHoldQty::sellableForProduct($product) : 0;
            $lines[] = [
                'inventory_item_gid' => $itemGid,
                'quantity' => $quantity,
            ];
        }

        $result = $this->inventoryWriter->setAvailableAtLocation($locationGid, $lines);

        return [
            'pushed' => (int) $result['pushed'],
            'failed' => (int) $result['failed'],
            'missing_mirror' => $missing,
            'errors' => array_merge($errors, $result['errors']),
        ];
    }

    public function newProgressToken(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @return array{message: string, done: int, total: int}|null
     */
    public function readProgress(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $payload = Cache::get($this->progressKey($token));

        return is_array($payload) ? $payload : null;
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function normalizeSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $trimmed = strtoupper(trim($sku));
            if ($trimmed === '') {
                continue;
            }
            $out[$trimmed] = $trimmed;
        }

        return array_values($out);
    }

    /**
     * @param  list<string>  $skus
     */
    private function refreshInventoryLevels(array $skus): int
    {
        $mirrors = $this->mirrors->resolveMany($skus);
        $itemGids = [];
        foreach ($mirrors as $mirror) {
            $gid = trim((string) ($mirror['inventory_item_gid'] ?? ''));
            if ($gid !== '') {
                $itemGids[$gid] = $gid;
            }
        }
        if ($itemGids === []) {
            return 0;
        }

        $metrics = new ShopifySyncMetrics;
        $this->inventoryLevelSync->syncInventoryItemGids(
            $this->shopify,
            array_values($itemGids),
            $metrics,
        );

        return count($itemGids);
    }

    private function writeProgress(?string $token, string $message, int $done, int $total): void
    {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            return;
        }

        Cache::put($this->progressKey($token), [
            'message' => $message,
            'done' => $done,
            'total' => max(1, $total),
        ], 120);
    }

    private function progressKey(string $token): string
    {
        return 'inventory_placement_sync:'.$token;
    }
}
