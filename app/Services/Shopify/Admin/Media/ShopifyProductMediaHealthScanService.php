<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Media;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\DTOs\Shopify\ShopifyMediaHealthProductIssueDTO;
use App\DTOs\Shopify\ShopifyMediaHealthScanResultDTO;
use App\Models\Product;
use App\Models\Shopify\ShopifyProduct;
use App\Services\Products\ShopifyContentExportService;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use Illuminate\Database\Eloquent\Collection;

final class ShopifyProductMediaHealthScanService
{
    private const int MEDIA_PAGE_SIZE = 50;

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyContentExportService $contentExport,
        private readonly ShopifyProductMediaFailureClassifier $failureClassifier,
    ) {}

    /**
     * @param  (callable(int, int): void)|null  $onProgress  ($done, $total)
     */
    public function scanFullCatalog(?callable $onProgress = null): ShopifyMediaHealthScanResultDTO
    {
        $products = $this->catalogCandidates();

        return $this->scanProducts($products, $onProgress);
    }

    /**
     * @return Collection<int, Product>
     */
    public function catalogCandidates(): Collection
    {
        return Product::query()
            ->with(['shopifyImageAssets'])
            ->notArchived()
            ->whereNotNull('handle')
            ->where('handle', '<>', '')
            ->whereHas('shopifyImageAssets', static function ($query): void {
                $query->where('shopify_enabled', true)->where('kind', 'image');
            })
            ->orderBy('sku')
            ->get();
    }

    /**
     * @param  Collection<int, Product>|iterable<int, Product>  $products
     * @param  (callable(int, int): void)|null  $onProgress
     */
    public function scanProducts(iterable $products, ?callable $onProgress = null): ShopifyMediaHealthScanResultDTO
    {
        $issues = [];
        $scanned = 0;
        $skipped = 0;
        $list = $products instanceof Collection ? $products->values() : collect($products)->values();
        $total = $list->count();

        foreach ($list as $index => $product) {
            if ($onProgress !== null) {
                $onProgress($index + 1, $total);
            }

            if (! $product instanceof Product) {
                $skipped++;

                continue;
            }

            $issue = $this->assessProduct($product);
            if ($issue === null) {
                $skipped++;

                continue;
            }

            $scanned++;
            if ($issue->needsRepair()) {
                $issues[] = $issue;
            }
        }

        return new ShopifyMediaHealthScanResultDTO($scanned, $skipped, $issues);
    }

    public function assessProduct(Product $product): ?ShopifyMediaHealthProductIssueDTO
    {
        $handle = is_string($product->handle) ? trim($product->handle) : '';
        if ($handle === '') {
            return null;
        }

        $expected = count($this->contentExport->pushableShopifyImageAssets($product));
        if ($expected === 0) {
            return null;
        }

        $mirror = ShopifyProduct::query()->where('handle', $handle)->first();
        $gid = is_string($mirror->gid ?? null) ? trim($mirror->gid) : '';
        if ($gid === '') {
            return null;
        }

        $counts = $this->mediaStatusCounts($gid);

        return new ShopifyMediaHealthProductIssueDTO(
            productUuid: (string) $product->uuid,
            sku: (string) $product->sku,
            handle: $handle,
            shopifyProductGid: $gid,
            expectedImages: $expected,
            readyImages: $counts['ready'],
            failedImages: $counts['failed'],
            processingImages: $counts['processing'],
        );
    }

    /**
     * @return array{ready: int, failed: int, processing: int}
     */
    private function mediaStatusCounts(string $productGid): array
    {
        $ready = 0;
        $failed = 0;
        $processing = 0;
        $after = null;

        do {
            $response = $this->client->query(ShopifyAdminGraphQlQueries::PRODUCT_MEDIA_STATUS, [
                'id' => $productGid,
                'first' => self::MEDIA_PAGE_SIZE,
                'after' => $after,
            ]);

            $media = is_array($response['data']['product']['media'] ?? null)
                ? $response['data']['product']['media']
                : [];
            $nodes = is_array($media['nodes'] ?? null) ? $media['nodes'] : [];

            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $contentType = is_string($node['mediaContentType'] ?? null) ? strtoupper(trim($node['mediaContentType'])) : '';
                if ($contentType !== '' && $contentType !== 'IMAGE') {
                    continue;
                }

                $status = is_string($node['status'] ?? null) ? strtoupper(trim($node['status'])) : '';
                $errors = $this->failureClassifier->normalizeMediaErrors(
                    is_array($node['mediaErrors'] ?? null) ? $node['mediaErrors'] : [],
                );

                if ($status === 'READY') {
                    $ready++;
                } elseif ($status === 'FAILED') {
                    if ($this->failureClassifier->isFileSizeLimitFailure($errors)) {
                        continue;
                    }
                    $failed++;
                } elseif ($status === 'PROCESSING' || $status === 'UPLOADED') {
                    $processing++;
                }
            }

            $pageInfo = is_array($media['pageInfo'] ?? null) ? $media['pageInfo'] : [];
            $hasNext = ($pageInfo['hasNextPage'] ?? false) === true;
            $after = $hasNext && is_string($pageInfo['endCursor'] ?? null) ? $pageInfo['endCursor'] : null;
        } while ($after !== null);

        return [
            'ready' => $ready,
            'failed' => $failed,
            'processing' => $processing,
        ];
    }
}
