<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\Exceptions\Shopify\ShopifyAdminConfigurationException;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Models\Product;
use App\Models\StorePreorder;
use Throwable;

/**
 * Removes sp:store-preorder from Shopify when a closed offer has stock received on a PO
 * so listings become normal retail (Add to cart) instead of Preorder closed.
 *
 * Call sites: PO received_date first set, Apply received, Mark published (idempotent).
 */
final class StorePreorderGraduateReceivedProductsService
{
    public function __construct(
        private readonly StorePreorderStorefrontEligibility $eligibility,
        private readonly StorePreorderShopifyShelfSyncService $shelfSync,
    ) {}

    /**
     * @param  list<int>  $productIds
     * @return array{untagged: int, skipped: int, failed: int, failures: list<string>}
     */
    public function graduateByProductIds(array $productIds): array
    {
        $untagged = 0;
        $skipped = 0;
        $failed = 0;
        /** @var list<string> $failures */
        $failures = [];

        $ids = [];
        foreach ($productIds as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $ids[$n] = $n;
            }
        }

        if ($ids === []) {
            return [
                'untagged' => 0,
                'skipped' => 0,
                'failed' => 0,
                'failures' => [],
            ];
        }

        $products = Product::query()
            ->whereIn('id', array_values($ids))
            ->get(['id', 'sku']);

        foreach ($products as $product) {
            $result = $this->graduateOne($product);
            if ($result === 'untagged') {
                $untagged++;
            } elseif ($result === 'skipped') {
                $skipped++;
            } else {
                $failed++;
                $failures[] = $result;
            }
        }

        return [
            'untagged' => $untagged,
            'skipped' => $skipped,
            'failed' => $failed,
            'failures' => $failures,
        ];
    }

    private function graduateOne(Product $product): string
    {
        $sku = trim((string) $product->sku);
        if ($sku === '') {
            return 'skipped';
        }

        $offer = StorePreorder::query()
            ->where('product_id', (int) $product->id)
            ->orderByDesc('id')
            ->first();

        if (! $offer instanceof StorePreorder) {
            return 'skipped';
        }

        if ($this->eligibility->shouldExposeOffer($offer, (int) $product->id)) {
            return 'skipped';
        }

        try {
            $action = $this->shelfSync->syncSku($sku);
        } catch (ShopifyAdminConfigurationException|ShopifyGraphQlException|Throwable $e) {
            return $sku.': '.$e->getMessage();
        }

        return $action === 'untagged' ? 'untagged' : 'skipped';
    }
}
