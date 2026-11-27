<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DAL\Products\ProductRepository;
use App\Models\Product;
use App\Services\Plamod\PlamodStockWatchCreateService;

final class ProductBulkPlamodStockWatchService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly PlamodStockWatchCreateService $stockWatchCreate,
    ) {}

    /**
     * @param  array<int, string>  $productUuids
     * @return array{
     *     created: int,
     *     skipped_duplicates: array<int, string>,
     *     skipped_watch_off: array<int, string>,
     *     skipped_not_plamod: int,
     *     skipped_missing_sku: int
     * }
     */
    public function addFromProductUuids(array $productUuids): array
    {
        if ($productUuids === []) {
            return [
                'created' => 0,
                'skipped_duplicates' => [],
                'skipped_watch_off' => [],
                'skipped_not_plamod' => 0,
                'skipped_missing_sku' => 0,
            ];
        }

        $products = $this->products->findByUuids($productUuids);

        $parsed = [];
        $skippedNotPlamod = 0;
        $skippedMissingSku = 0;

        foreach ($products as $product) {
            if (! $this->isPlamodVendor($product)) {
                $skippedNotPlamod++;

                continue;
            }

            $sku = trim((string) $product->sku);
            if ($sku === '') {
                $skippedMissingSku++;

                continue;
            }

            $parsed[] = [
                'sku' => $sku,
                'pdp_url' => 'https://plamod.com/retailer/products/'.rawurlencode($sku),
                'product_name' => trim((string) ($product->description ?? '')) ?: null,
            ];
        }

        $result = $this->stockWatchCreate->createFromParsedRows($parsed);

        return [
            'created' => count($result['created']),
            'skipped_duplicates' => $result['skipped_duplicates'],
            'skipped_watch_off' => $result['skipped_watch_off'],
            'skipped_not_plamod' => $skippedNotPlamod,
            'skipped_missing_sku' => $skippedMissingSku,
        ];
    }

    private function isPlamodVendor(Product $product): bool
    {
        return strcasecmp(trim((string) ($product->vendor ?? '')), 'Plamod') === 0;
    }
}
