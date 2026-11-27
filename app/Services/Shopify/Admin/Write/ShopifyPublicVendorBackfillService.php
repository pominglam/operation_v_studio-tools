<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Models\Product;
use App\Support\Shopify\ShopifyPublicVendorResolver;
use Illuminate\Support\Facades\DB;

final class ShopifyPublicVendorBackfillService
{
    /** @var list<string> */
    public const PHASE1_SAMPLE_SKUS = [
        '5055610',
        'KOTO-KP682',
        '5072032',
        '5068562',
        '5061389',
        'GSC66817',
        'OVS-snaa-knights-of-the-round-thunderstorm-mordred',
        'MS-JD3H',
        '5055586',
        '5057065',
        '5055727',
        '5068353',
        '5057417',
        '5056759',
        '5061620',
        '5057943',
        '5055332',
        'MS-112',
        'B523',
        '5074303',
    ];

    public function __construct(
        private readonly ShopifyProductMirrorBySkuResolver $mirrorResolver,
        private readonly ShopifyPublicVendorOnlyUpdateService $vendorUpdate,
    ) {}

    /**
     * @return array{
     *   total_products: int,
     *   with_shopify_mirror: int,
     *   verified_manufacturer: int,
     *   missing_or_unresolved_manufacturer: int,
     *   vendor_already_correct: int,
     *   vendor_needs_update: int,
     *   no_mirror: int,
     * }
     */
    public function dryRun(): array
    {
        $stats = $this->emptyStats();

        foreach ($this->buildRows() as $row) {
            $stats['total_products']++;
            $this->accumulateRow($stats, $this->rowWithLiveVendorForDryRun($row));
        }

        return $stats;
    }

    /**
     * @param  list<string>  $skus
     * @return array{attempted: int, updated: int, skipped: int, errors: list<string>}
     */
    public function applyForSkus(array $skus): array
    {
        $result = ['attempted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($skus as $sku) {
            $sku = trim($sku);
            if ($sku === '') {
                continue;
            }

            $product = Product::query()->where('sku', '=', $sku)->first();
            if (! $product instanceof Product) {
                $result['errors'][] = "{$sku}: ERP product not found";
                $result['skipped']++;

                continue;
            }

            $result['attempted']++;
            $outcome = $this->applyForProduct($product);
            if ($outcome === 'updated') {
                $result['updated']++;
            } elseif ($outcome === 'skipped') {
                $result['skipped']++;
            } else {
                $result['errors'][] = "{$sku}: {$outcome}";
                $result['skipped']++;
            }
        }

        return $result;
    }

    /**
     * @return array{attempted: int, updated: int, skipped: int, errors: list<string>}
     */
    public function applyAllEligible(): array
    {
        $result = ['attempted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($this->buildRows() as $row) {
            if ($row['needs_update'] !== true) {
                continue;
            }

            $product = Product::query()->where('sku', '=', $row['sku'])->first();
            if (! $product instanceof Product) {
                continue;
            }

            $result['attempted']++;
            $outcome = $this->applyForProduct($product);
            if ($outcome === 'updated') {
                $result['updated']++;
            } elseif ($outcome === 'skipped') {
                $result['skipped']++;
            } else {
                $result['errors'][] = "{$row['sku']}: {$outcome}";
                $result['skipped']++;
            }
        }

        return $result;
    }

    /**
     * @return array{
     *   total_products: int,
     *   with_shopify_mirror: int,
     *   verified_manufacturer: int,
     *   missing_or_unresolved_manufacturer: int,
     *   vendor_already_correct: int,
     *   vendor_needs_update: int,
     *   no_mirror: int,
     * }
     */
    private function emptyStats(): array
    {
        return [
            'total_products' => 0,
            'with_shopify_mirror' => 0,
            'verified_manufacturer' => 0,
            'missing_or_unresolved_manufacturer' => 0,
            'vendor_already_correct' => 0,
            'vendor_needs_update' => 0,
            'no_mirror' => 0,
        ];
    }

    /**
     * @param  array<string, int>  $stats
     * @param  array{sku: string, resolved_vendor: string|null, current_vendor: string|null, has_mirror: bool, needs_update: bool}  $row
     */
    private function accumulateRow(array &$stats, array $row): void
    {
        if ($row['has_mirror']) {
            $stats['with_shopify_mirror']++;
        } else {
            $stats['no_mirror']++;
        }

        if ($row['resolved_vendor'] === null) {
            $stats['missing_or_unresolved_manufacturer']++;
        } else {
            $stats['verified_manufacturer']++;
            if ($row['needs_update']) {
                $stats['vendor_needs_update']++;
            } else {
                $stats['vendor_already_correct']++;
            }
        }
    }

    /**
     * @return list<array{sku: string, resolved_vendor: string|null, current_vendor: string|null, has_mirror: bool, needs_update: bool}>
     */
    private function buildRows(): array
    {
        /** @var array<string, string> $vendorByGid */
        $vendorByGid = DB::table('shopify_products')
            ->pluck('vendor', 'gid')
            ->mapWithKeys(static fn (mixed $v, mixed $gid): array => [
                (string) $gid => is_string($v) ? trim($v) : '',
            ])
            ->all();

        $rows = [];
        Product::query()
            ->select(['id', 'sku', 'manufacturer', 'handle'])
            ->orderBy('id')
            ->chunkById(200, function ($products) use (&$rows, $vendorByGid): void {
                /** @var list<string> $skus */
                $skus = $products->pluck('sku')->map(static fn ($s): string => (string) $s)->all();
                $mirrors = $this->mirrorResolver->resolveMany($skus);

                foreach ($products as $product) {
                    if (! $product instanceof Product) {
                        continue;
                    }

                    $rows[] = $this->rowForProduct($product, $mirrors, $vendorByGid);
                }
            });

        return $rows;
    }

    /**
     * @param  array<string, array{product_gid: string, variant_gid: string, inventory_item_gid: string|null, shopify_handle: string|null, shopify_status: string|null}>  $mirrors
     * @param  array<string, string>  $vendorByGid
     * @return array{sku: string, resolved_vendor: string|null, current_vendor: string|null, has_mirror: bool, needs_update: bool}
     */
    private function rowForProduct(Product $product, array $mirrors, array $vendorByGid): array
    {
        $sku = (string) $product->sku;
        $resolved = ShopifyPublicVendorResolver::forProduct($product);
        $mirror = $mirrors[$sku] ?? null;
        $current = null;
        if (is_array($mirror)) {
            $gid = $mirror['product_gid'];
            $current = $vendorByGid[$gid] ?? '';
            $current = $current !== '' ? $current : null;
        }

        $needsUpdate = $resolved !== null
            && is_array($mirror)
            && $this->mirrorResolver->isUpsertableMirror($mirror)
            && $current !== $resolved;

        return [
            'sku' => $sku,
            'resolved_vendor' => $resolved,
            'current_vendor' => $current,
            'has_mirror' => is_array($mirror),
            'needs_update' => $needsUpdate,
        ];
    }

    /**
     * When mirror Vendor differs from resolver, confirm against live Shopify (mirror may be stale).
     *
     * @param  array{sku: string, resolved_vendor: string|null, current_vendor: string|null, has_mirror: bool, needs_update: bool}  $row
     * @return array{sku: string, resolved_vendor: string|null, current_vendor: string|null, has_mirror: bool, needs_update: bool}
     */
    private function rowWithLiveVendorForDryRun(array $row): array
    {
        $resolved = $row['resolved_vendor'];
        if ($resolved === null || $row['has_mirror'] !== true) {
            return $row;
        }

        if ($row['current_vendor'] === $resolved) {
            $row['needs_update'] = false;

            return $row;
        }

        $mirror = $this->mirrorResolver->resolve($row['sku']);
        if ($mirror === null || ! $this->mirrorResolver->isUpsertableMirror($mirror)) {
            return $row;
        }

        $snapshot = $this->vendorUpdate->fetchVerificationSnapshot($mirror['product_gid']);
        if (! is_array($snapshot)) {
            return $row;
        }

        $liveVendor = is_string($snapshot['vendor'] ?? null) ? trim($snapshot['vendor']) : '';
        $liveVendor = $liveVendor !== '' ? $liveVendor : null;
        $row['current_vendor'] = $liveVendor;
        $row['needs_update'] = $liveVendor !== $resolved;

        return $row;
    }

    private function applyForProduct(Product $product): string
    {
        $resolved = ShopifyPublicVendorResolver::forProduct($product);
        if ($resolved === null) {
            return 'skipped';
        }

        $mirror = $this->mirrorResolver->resolve((string) $product->sku);
        if ($mirror === null || ! $this->mirrorResolver->isUpsertableMirror($mirror)) {
            return 'skipped';
        }

        $before = $this->vendorUpdate->fetchVerificationSnapshot($mirror['product_gid']);
        if (! is_array($before)) {
            return 'missing Shopify snapshot';
        }

        $currentVendor = is_string($before['vendor'] ?? null) ? trim($before['vendor']) : '';
        if ($currentVendor === $resolved) {
            return 'skipped';
        }

        $this->vendorUpdate->updateVendorForBatchProduct(
            $product,
            $mirror['product_gid'],
            $resolved,
        );

        $after = $this->vendorUpdate->fetchVerificationSnapshot($mirror['product_gid']);
        if (! is_array($after)) {
            return 'post-update snapshot missing';
        }

        $this->vendorUpdate->assertOnlyVendorChanged($before, $after, $resolved);

        return 'updated';
    }
}
