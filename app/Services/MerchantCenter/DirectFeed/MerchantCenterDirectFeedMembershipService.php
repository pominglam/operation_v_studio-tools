<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use App\Models\Product;
use App\Services\MerchantCenter\Exceptions\MerchantCenterDirectFeedGenerationException;
use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use App\Support\Products\AgentTestSkuGuard;

final class MerchantCenterDirectFeedMembershipService
{
    public function __construct(
        private readonly MerchantCenterInitialBatchLoader $batchLoader,
        private readonly MerchantCenterLaunchEligibility $eligibility,
        private readonly MerchantCenterDirectFeedMirrorSnapshotService $mirrorSnapshot,
        private readonly MerchantCenterDirectFeedShopifySnapshotService $liveSnapshot,
        private readonly MerchantCenterDirectFeedGate $gate,
    ) {}

    /**
     * @return list<array{
     *   sku: string,
     *   handle: string,
     *   title: string,
     *   resolved_public_brand: string,
     *   current_shopify_vendor: string,
     *   proposed_shopify_vendor: string,
     *   gtin: string,
     *   price: string,
     *   in_stock: string,
     *   description_safe: string,
     *   preorder: string,
     * }>
     */
    public function membershipRows(): array
    {
        $batchPath = base_path((string) config('merchant_center.initial_batch_csv'));
        $initial = $this->batchLoader->loadValidated($batchPath);

        if (! (bool) config('merchant_center.direct_feed.expand_model_kits', false)) {
            return $initial;
        }

        $initialSkus = array_fill_keys(array_column($initial, 'sku'), true);
        $additional = [];

        $candidates = Product::query()
            ->whereNull('archived_at')
            ->where('published_on_shopify', '=', true)
            ->where(function ($query): void {
                $query->whereRaw('LOWER(main_type) = ?', ['model kit'])
                    ->orWhereRaw('LOWER(department) LIKE ?', ['%model kit%']);
            })
            ->tap(static fn ($query) => AgentTestSkuGuard::excludeFromProductQuery($query))
            ->orderBy('sku')
            ->get();

        foreach ($candidates as $product) {
            if (! $product instanceof Product) {
                continue;
            }
            $sku = (string) $product->sku;
            if (isset($initialSkus[$sku])) {
                continue;
            }
            if (AgentTestSkuGuard::isAgentTestSku($sku, (string) $product->description)) {
                continue;
            }
            if ($this->isToolsOrSupplies($product)) {
                continue;
            }

            $snapshot = $this->resolveSnapshotForEligibility($sku);
            if ($snapshot === null || strtoupper($snapshot['status']) !== 'ACTIVE') {
                continue;
            }

            $row = $this->stubRow($product, $snapshot);

            try {
                $this->gate->assertEligible($product, $row, $snapshot);
            } catch (MerchantCenterDirectFeedGenerationException) {
                continue;
            }

            $additional[] = $row;
        }

        usort($additional, static fn (array $a, array $b): int => strcmp($a['sku'], $b['sku']));

        return array_merge($initial, $additional);
    }

    /**
     * @return array<string, mixed>
     */
    public function expansionReport(): array
    {
        $batchPath = base_path((string) config('merchant_center.initial_batch_csv'));
        $initial = $this->batchLoader->loadValidated($batchPath);
        $initialSkus = array_fill_keys(array_column($initial, 'sku'), true);

        $excluded = [
            'preorder' => 0,
            'identifier' => 0,
            'brand' => 0,
            'description' => 0,
            'image' => 0,
            'other' => 0,
        ];
        $coverage = [];
        $additionalEligible = [];
        $availability = ['in_stock' => 0, 'out_of_stock' => 0];

        $products = Product::query()
            ->whereNull('archived_at')
            ->where('published_on_shopify', '=', true)
            ->where(function ($query): void {
                $query->whereRaw('LOWER(main_type) = ?', ['model kit'])
                    ->orWhereRaw('LOWER(department) LIKE ?', ['%model kit%']);
            })
            ->tap(static fn ($query) => AgentTestSkuGuard::excludeFromProductQuery($query))
            ->orderBy('sku')
            ->get();

        foreach ($products as $product) {
            if (! $product instanceof Product) {
                continue;
            }
            $sku = (string) $product->sku;
            if (isset($initialSkus[$sku])) {
                continue;
            }
            if (AgentTestSkuGuard::isAgentTestSku($sku, (string) $product->description)) {
                continue;
            }
            if ($this->isToolsOrSupplies($product)) {
                continue;
            }

            $snapshot = $this->resolveSnapshotForEligibility($sku);
            if ($snapshot === null) {
                $excluded['other']++;

                continue;
            }
            if (strtoupper($snapshot['status']) !== 'ACTIVE') {
                $excluded['other']++;

                continue;
            }

            $row = $this->stubRow($product, $snapshot);

            try {
                $this->gate->assertEligible($product, $row, $snapshot);
            } catch (MerchantCenterDirectFeedGenerationException $e) {
                $this->bucketExclusion($excluded, $e->getMessage());

                continue;
            }

            $additionalEligible[] = $sku;
            $qty = $snapshot['inventory_quantity'];
            $availability[$qty > 0 ? 'in_stock' : 'out_of_stock']++;

            $brand = $this->gate->resolvePublicBrand($row, $snapshot);
            $coverage[$brand] = ($coverage[$brand] ?? 0) + 1;
        }

        ksort($coverage);

        return [
            'existing_feed' => count($initial),
            'additional_eligible_model_kits' => count($additionalEligible),
            'proposed_total' => count($initial) + count($additionalEligible),
            'additional_availability' => $availability,
            'coverage_by_brand' => $coverage,
            'excluded_model_kits' => $excluded,
        ];
    }

    /**
     * @param  array{
     *   title: string,
     *   handle: string,
     *   vendor: string,
     *   tags: list<string>,
     *   image_url: string,
     *   image_width: int|null,
     *   image_height: int|null,
     *   price: float,
     *   barcode: string,
     *   inventory_quantity: int,
     * }  $snapshot
     * @return array{
     *   sku: string,
     *   handle: string,
     *   title: string,
     *   resolved_public_brand: string,
     *   current_shopify_vendor: string,
     *   proposed_shopify_vendor: string,
     *   gtin: string,
     *   price: string,
     *   in_stock: string,
     *   description_safe: string,
     *   preorder: string,
     * }
     */
    private function stubRow(Product $product, array $snapshot): array
    {
        $proposed = $this->eligibility->proposedShopifyVendor($product) ?? '';
        $brand = $snapshot['vendor'] !== '' ? $snapshot['vendor'] : $proposed;
        $gtin = $snapshot['barcode'] !== '' ? $snapshot['barcode'] : (string) ($product->barcode ?? '');

        return [
            'sku' => (string) $product->sku,
            'handle' => $snapshot['handle'] !== '' ? $snapshot['handle'] : (string) ($product->handle ?? ''),
            'title' => $snapshot['title'] !== '' ? $snapshot['title'] : (string) $product->description,
            'resolved_public_brand' => $brand,
            'current_shopify_vendor' => $snapshot['vendor'],
            'proposed_shopify_vendor' => $proposed !== '' ? $proposed : $brand,
            'gtin' => $gtin,
            'price' => number_format($snapshot['price'], 2, '.', ''),
            'in_stock' => $snapshot['inventory_quantity'] > 0 ? 'yes' : 'no',
            'description_safe' => 'yes',
            'preorder' => 'no',
        ];
    }

    /**
     * @return array{
     *   title: string,
     *   handle: string,
     *   vendor: string,
     *   status: string,
     *   tags: list<string>,
     *   image_url: string,
     *   image_width: int|null,
     *   image_height: int|null,
     *   price: float,
     *   barcode: string,
     *   inventory_quantity: int,
     * }|null
     */
    private function resolveSnapshotForEligibility(string $sku): ?array
    {
        $mirror = $this->mirrorSnapshot->snapshotForSku($sku);
        if ($mirror === null) {
            return null;
        }

        if ($mirror['image_url'] !== '' && str_starts_with($mirror['image_url'], 'https://')) {
            return $mirror;
        }

        $live = $this->liveSnapshot->snapshotForSku($sku);
        if ($live === null) {
            return $mirror;
        }

        return [
            'title' => $live['title'] !== '' ? $live['title'] : $mirror['title'],
            'handle' => $live['handle'] !== '' ? $live['handle'] : $mirror['handle'],
            'vendor' => $live['vendor'] !== '' ? $live['vendor'] : $mirror['vendor'],
            'status' => $mirror['status'],
            'tags' => $live['tags'] !== [] ? $live['tags'] : $mirror['tags'],
            'image_url' => $live['image_url'],
            'image_width' => $live['image_width'],
            'image_height' => $live['image_height'],
            'price' => $live['price'] > 0 ? $live['price'] : $mirror['price'],
            'barcode' => $live['barcode'] !== '' ? $live['barcode'] : $mirror['barcode'],
            'inventory_quantity' => $live['inventory_quantity'],
        ];
    }

    private function isToolsOrSupplies(Product $product): bool
    {
        $mainType = strtolower(trim((string) $product->main_type));
        $department = strtolower(trim((string) ($product->department ?? '')));

        return $mainType === 'tools'
            || str_contains($department, 'tool')
            || str_contains($department, 'supplies');
    }

    /**
     * @param  array<string, int>  $excluded
     */
    private function bucketExclusion(array &$excluded, string $reason): void
    {
        if (str_contains($reason, 'preorder')) {
            $excluded['preorder']++;
        } elseif (str_contains($reason, 'gtin') || str_contains($reason, 'identifier')) {
            $excluded['identifier']++;
        } elseif (str_contains($reason, 'brand')) {
            $excluded['brand']++;
        } elseif (str_contains($reason, 'description')) {
            $excluded['description']++;
        } elseif (str_contains($reason, 'image')) {
            $excluded['image']++;
        } else {
            $excluded['other']++;
        }
    }
}
