<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DAL\Products\ProductRepository;
use App\DTOs\Products\ModelKitSeriesPatchDTO;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Models\Product;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Support\Facades\DB;

final class ModelKitSeriesApplyService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ShopifyProductPushBySkusService $shopifyPush,
    ) {}

    /**
     * @param  list<ModelKitSeriesPatchDTO|array{sku: string, series?: ?string, note?: string, product_line?: ?string}>  $patches
     * @return array{applied: int, push_skus: list<string>, shopify_succeeded: int, shopify_failed: int, errors: list<string>}
     */
    public function applyPatches(array $patches, bool $dryRun, bool $pushShopify): array
    {
        /** @var list<string> $pushSkus */
        $pushSkus = [];
        $applied = 0;
        /** @var list<string> $errors */
        $errors = [];

        foreach ($patches as $patch) {
            $dto = $patch instanceof ModelKitSeriesPatchDTO
                ? $patch
                : $this->patchFromArray($patch);

            $product = Product::query()->where('sku', $dto->sku)->first();
            if ($product === null) {
                $errors[] = "MISSING SKU: {$dto->sku}";

                continue;
            }

            if ($dryRun) {
                $applied++;

                continue;
            }

            DB::transaction(function () use ($product, $dto): void {
                $product->series = $dto->series;
                if ($dto->productLine !== null) {
                    $product->product_line = $dto->productLine !== '' ? $dto->productLine : null;
                }
                $this->products->save($product);
            });
            $pushSkus[] = $dto->sku;
            $applied++;
        }

        $shopifySucceeded = 0;
        $shopifyFailed = 0;

        if (! $dryRun && $pushShopify && $pushSkus !== []) {
            $rows = $this->shopifyPush->push($pushSkus, new ShopifyProductPushOptionsDTO(
                info: true,
                images: false,
                quantities: false,
                price: false,
                publishStatus: false,
                salesChannels: false,
            ));
            $shopifySucceeded = count(array_filter($rows, static fn (array $row): bool => $row['action'] !== 'error'));
            $shopifyFailed = count($rows) - $shopifySucceeded;
            foreach ($rows as $row) {
                if ($row['action'] === 'error') {
                    $errors[] = "{$row['sku']}: {$row['tags']}";
                }
            }
        }

        return [
            'applied' => $applied,
            'push_skus' => $pushSkus,
            'shopify_succeeded' => $shopifySucceeded,
            'shopify_failed' => $shopifyFailed,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array{sku: string, series?: ?string, note?: string, product_line?: ?string}  $entry
     */
    private function patchFromArray(array $entry): ModelKitSeriesPatchDTO
    {
        $series = array_key_exists('series', $entry)
            ? ($entry['series'] !== null ? trim((string) $entry['series']) : null)
            : null;
        if ($series === '') {
            $series = null;
        }

        return new ModelKitSeriesPatchDTO(
            sku: trim((string) $entry['sku']),
            series: $series,
            reason: isset($entry['note']) ? trim((string) $entry['note']) : 'approved json',
            productLine: isset($entry['product_line']) ? trim((string) $entry['product_line']) : null,
        );
    }
}
