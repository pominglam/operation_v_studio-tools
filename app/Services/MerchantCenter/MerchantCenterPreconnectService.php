<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter;

use App\Models\Product;
use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Write\ShopifyGooglePublicationAllowlistService;
use App\Services\Shopify\Admin\Write\ShopifyGooglePublicationMembershipService;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;
use App\Services\Shopify\Admin\Write\ShopifyPublicVendorOnlyUpdateService;
use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Facades\File;

final class MerchantCenterPreconnectService
{
    /** @var list<string> */
    private array $vendorExceptions = [];

    public function __construct(
        private readonly MerchantCenterInitialBatchLoader $batchLoader,
        private readonly ShopifyGooglePublicationMembershipService $membershipService,
        private readonly ShopifyGooglePublicationAllowlistService $googlePublication,
        private readonly ShopifyProductMirrorBySkuResolver $mirrorResolver,
        private readonly ShopifyPublicVendorOnlyUpdateService $vendorUpdate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dryRun(): array
    {
        $batch = $this->loadBatch();
        $pubGid = (string) config('merchant_center.google_publication_gid');
        $membership = $this->membershipService->fetchAllProductNodes($pubGid);

        return $this->buildDiffReport($batch, $membership);
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(): array
    {
        $dry = $this->dryRun();
        $batch = $this->loadBatch();
        $pubGid = (string) config('merchant_center.google_publication_gid');
        $batchSkus = array_column($batch, 'sku');
        $skuToRow = [];
        foreach ($batch as $row) {
            $skuToRow[$row['sku']] = $row;
        }

        $removed = 0;
        foreach ($dry['non_batch_gids'] as $item) {
            $this->googlePublication->unpublishProductGid($item['product_gid'], implode(',', $item['skus']));
            $removed++;
        }

        $added = 0;
        foreach ($dry['missing_batch_skus'] as $sku) {
            $mirror = $this->mirrorResolver->resolve($sku);
            if ($mirror === null) {
                continue;
            }
            $this->googlePublication->publishProductGid($mirror['product_gid'], $sku);
            $added++;
        }

        $vendorAttempted = 0;
        $vendorSuccess = 0;
        foreach ($batchSkus as $sku) {
            $row = $skuToRow[$sku];
            $product = Product::query()->where('sku', '=', $sku)->first();
            $mirror = $this->mirrorResolver->resolve($sku);
            if (! $product instanceof Product || $mirror === null) {
                $this->vendorExceptions[] = "{$sku}: missing ERP or mirror";
                if ($mirror !== null) {
                    $this->googlePublication->unpublishProductGid($mirror['product_gid'], $sku);
                }

                continue;
            }

            try {
                $before = $this->vendorUpdate->fetchVerificationSnapshot($mirror['product_gid']);
                $this->vendorUpdate->updateVendorForBatchProduct(
                    $product,
                    $mirror['product_gid'],
                    $row['proposed_shopify_vendor'],
                );
                $after = $this->vendorUpdate->fetchVerificationSnapshot($mirror['product_gid']);
                if (is_array($before) && is_array($after)) {
                    $this->vendorUpdate->assertOnlyVendorChanged($before, $after, $row['proposed_shopify_vendor']);
                }
                $vendorAttempted++;
                $vendorSuccess++;
            } catch (\Throwable $e) {
                $this->vendorExceptions[] = "{$sku}: {$e->getMessage()}";
                try {
                    $this->googlePublication->unpublishProductGid($mirror['product_gid'], $sku);
                } catch (\Throwable) {
                    // logged upstream
                }
            }
        }

        $membershipAfter = $this->membershipService->fetchAllProductNodes($pubGid);
        $final = $this->buildDiffReport($batch, $membershipAfter);
        $this->writeOutputs($batch, $membershipAfter, $final);

        return [
            'dry_before' => $dry,
            'publication_before_count' => $dry['publication_count'],
            'non_batch_removed' => $removed,
            'batch_added' => $added,
            'publication_after_count' => $final['publication_count'],
            'vendor_attempted' => $vendorAttempted,
            'vendor_success' => $vendorSuccess,
            'vendor_exceptions' => $this->vendorExceptions,
            'final' => $final,
            'deposit_preorder_guard' => $this->depositPreorderGuard($batchSkus),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function loadBatch(): array
    {
        $path = base_path((string) config('merchant_center.initial_batch_csv'));

        return $this->batchLoader->loadValidated($path);
    }

    /**
     * @param  list<array<string, string>>  $batch
     * @param  list<array{product_gid: string, handle: string, vendor: string, title: string, skus: list<string>}>  $membership
     * @return array<string, mixed>
     */
    private function buildDiffReport(array $batch, array $membership): array
    {
        $batchSkus = array_fill_keys(array_column($batch, 'sku'), true);
        $memberSkus = [];
        $gidBySku = [];
        $nonBatchGids = [];

        foreach ($membership as $node) {
            $inBatch = false;
            foreach ($node['skus'] as $sku) {
                $memberSkus[$sku] = true;
                $gidBySku[$sku] = $node['product_gid'];
                if (isset($batchSkus[$sku])) {
                    $inBatch = true;
                }
            }
            if (! $inBatch) {
                $nonBatchGids[] = $node;
            }
        }

        $missingBatch = [];
        foreach (array_keys($batchSkus) as $sku) {
            if (! isset($memberSkus[$sku])) {
                $missingBatch[] = $sku;
            }
        }

        $alreadyCorrect = count(array_keys($batchSkus)) - count($missingBatch);

        return [
            'publication_count' => count($membership),
            'batch_count' => count($batch),
            'already_correct_batch' => $alreadyCorrect,
            'non_batch_count' => count($nonBatchGids),
            'missing_batch_count' => count($missingBatch),
            'non_batch_gids' => $nonBatchGids,
            'missing_batch_skus' => $missingBatch,
            'gid_by_sku' => $gidBySku,
        ];
    }

    /**
     * @param  list<string>  $batchSkus
     * @return array{pass: bool, open_count: int, overlap: list<string>}
     */
    private function depositPreorderGuard(array $batchSkus): array
    {
        $openSkus = StorePreorder::query()
            ->where('status', '=', StorePreorderStatus::OPEN)
            ->join('products', 'products.id', '=', 'store_preorders.product_id')
            ->pluck('products.sku')
            ->map(static fn ($s) => (string) $s)
            ->all();

        $overlap = array_values(array_intersect($openSkus, $batchSkus));

        return [
            'pass' => $overlap === [],
            'open_count' => count($openSkus),
            'overlap' => $overlap,
        ];
    }

    /**
     * @param  list<array<string, string>>  $batch
     * @param  list<array{product_gid: string, handle: string, vendor: string, title: string, skus: list<string>}>  $membership
     * @param  array<string, mixed>  $final
     */
    private function writeOutputs(array $batch, array $membership, array $final): void
    {
        $skuInPub = [];
        $vendorBySku = [];
        foreach ($membership as $node) {
            foreach ($node['skus'] as $sku) {
                $skuInPub[$sku] = true;
                $vendorBySku[$sku] = $node['vendor'];
            }
        }

        $openSkus = array_fill_keys(
            StorePreorder::query()
                ->where('status', '=', StorePreorderStatus::OPEN)
                ->join('products', 'products.id', '=', 'store_preorders.product_id')
                ->pluck('products.sku')
                ->all(),
            true,
        );

        $csvPath = base_path('docs/planning/merchant-center-google-publication-final.csv');
        $fp = fopen($csvPath, 'wb');
        fputcsv($fp, [
            'SKU', 'Handle', 'Public Brand', 'Shopify Vendor', 'GTIN', 'Google Publication',
            'Initial Batch', 'Deposit Preorder', 'Final Ready', 'Notes',
        ]);
        foreach ($batch as $row) {
            $sku = $row['sku'];
            $inGoogle = isset($skuInPub[$sku]);
            $deposit = isset($openSkus[$sku]);
            fputcsv($fp, [
                $sku,
                $row['handle'],
                $row['resolved_public_brand'],
                $vendorBySku[$sku] ?? '',
                $row['gtin'],
                $inGoogle ? 'yes' : 'no',
                'yes',
                $deposit ? 'yes' : 'no',
                ($inGoogle && ! $deposit && ($vendorBySku[$sku] ?? '') === $row['proposed_shopify_vendor']) ? 'yes' : 'no',
                $this->vendorExceptionForSku($sku) !== null ? $this->vendorExceptionForSku($sku) : '',
            ]);
        }
        fclose($fp);

        $md = base_path('docs/planning/merchant-center-preconnect-final.md');
        File::put($md, $this->renderFinalMarkdown($final));
    }

    private function vendorExceptionForSku(string $sku): ?string
    {
        foreach ($this->vendorExceptions as $exception) {
            if (str_starts_with($exception, $sku.':')) {
                return $exception;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $final
     */
    private function renderFinalMarkdown(array $final): string
    {
        $unexpected = (int) $final['non_batch_count'];
        $missing = (int) $final['missing_batch_count'];
        $pubCount = (int) $final['publication_count'];
        $exceptions = count($this->vendorExceptions) > 0
            ? implode("\n", array_map(static fn (string $e): string => "- {$e}", $this->vendorExceptions))
            : '- none';

        return "# Merchant Center pre-connection final state\n\n"
            ."**Date:** 2026-10-09  \n"
            ."**Merchant Center connected:** NO  \n"
            ."**Google product sync:** NO  \n\n"
            ."## Google publication membership\n\n"
            ."| Metric | Value |\n| --- | ---: |\n"
            ."| Published to Google & YouTube | {$pubCount} |\n"
            ."| Approved initial batch | 100 |\n"
            ."| Unexpected non-batch | {$unexpected} |\n"
            ."| Missing approved batch | {$missing} |\n\n"
            ."## Vendor exceptions\n\n{$exceptions}\n";
    }
}
