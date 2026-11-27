<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use Illuminate\Support\Facades\DB;

final class ShopifyProductMirrorBySkuResolver
{
    /** @var array<int, string> */
    private const UPSERTABLE_STATUSES = ['ACTIVE', 'DRAFT'];

    /**
     * @param  array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }  $mirror
     */
    public function isUpsertableMirror(array $mirror): bool
    {
        $status = strtoupper(trim((string) ($mirror['shopify_status'] ?? '')));

        return $status !== '' && in_array($status, self::UPSERTABLE_STATUSES, true);
    }

    /**
     * @return array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }|null
     */
    public function resolve(string $sku): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        return $this->resolveMany([$sku])[$sku] ?? null;
    }

    /**
     * @param  array<int, string>  $skus
     * @return array<string, array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }>
     */
    public function resolveMany(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn (mixed $sku): string => trim((string) $sku),
            $skus,
        ), static fn (string $sku): bool => $sku !== '')));

        if ($skus === []) {
            return [];
        }

        $rows = DB::table('shopify_product_variants as spv')
            ->join('shopify_products as sp', 'sp.gid', '=', 'spv.product_gid')
            ->whereIn('spv.sku', $skus)
            ->select([
                'spv.sku',
                'sp.gid as product_gid',
                'spv.gid as variant_gid',
                'spv.inventory_item_gid',
                'sp.handle as shopify_handle',
                'sp.status as shopify_status',
            ])
            ->get();

        $erpHandlesBySku = DB::table('products')
            ->whereIn('sku', $skus)
            ->pluck('handle', 'sku')
            ->map(static fn (mixed $handle): string => is_string($handle) ? trim($handle) : '')
            ->all();

        /** @var array<string, list<object>> $candidatesBySku */
        $candidatesBySku = [];
        foreach ($rows as $row) {
            $sku = is_string($row->sku ?? null) ? trim($row->sku) : '';
            if ($sku === '') {
                continue;
            }
            $candidatesBySku[$sku][] = $row;
        }

        $mirrors = [];
        foreach ($candidatesBySku as $sku => $candidates) {
            $chosen = $this->chooseMirrorCandidate($candidates, $erpHandlesBySku[$sku] ?? '');
            if ($chosen === null) {
                continue;
            }

            $parsed = $this->mirrorFromCandidateRow($chosen);
            if ($parsed !== null) {
                $mirrors[$sku] = $parsed;
            }
        }

        $missingSkus = array_values(array_filter(
            $skus,
            static fn (string $sku): bool => ! array_key_exists($sku, $mirrors),
        ));

        if ($missingSkus !== []) {
            $mirrors = array_merge($mirrors, $this->resolveByMatchingErpHandle($missingSkus, $erpHandlesBySku));
        }

        return $mirrors;
    }

    /**
     * When variant SKU diverges from ERP (historical suffix) but ERP handle matches the Shopify product.
     *
     * @param  list<string>  $skus
     * @param  array<string, string>  $erpHandlesBySku
     * @return array<string, array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }>
     */
    private function resolveByMatchingErpHandle(array $skus, array $erpHandlesBySku): array
    {
        $skusWithHandle = array_values(array_filter(
            $skus,
            static fn (string $sku): bool => ($erpHandlesBySku[$sku] ?? '') !== '',
        ));

        if ($skusWithHandle === []) {
            return [];
        }

        $rows = DB::table('products as p')
            ->join('shopify_products as sp', 'sp.handle', '=', 'p.handle')
            ->join('shopify_product_variants as spv', 'spv.product_gid', '=', 'sp.gid')
            ->whereIn('p.sku', $skusWithHandle)
            ->whereIn('sp.status', self::UPSERTABLE_STATUSES)
            ->whereNotNull('p.handle')
            ->where('p.handle', '!=', '')
            ->select([
                'p.sku as erp_sku',
                'spv.sku as variant_sku',
                'sp.gid as product_gid',
                'spv.gid as variant_gid',
                'spv.inventory_item_gid',
                'sp.handle as shopify_handle',
                'sp.status as shopify_status',
            ])
            ->get();

        /** @var array<string, list<object>> $byErpSku */
        $byErpSku = [];
        foreach ($rows as $row) {
            $erpSku = is_string($row->erp_sku ?? null) ? trim($row->erp_sku) : '';
            if ($erpSku === '') {
                continue;
            }
            $byErpSku[$erpSku][] = $row;
        }

        $mirrors = [];
        foreach ($byErpSku as $erpSku => $candidates) {
            $chosen = $this->chooseMirrorCandidate($candidates, $erpHandlesBySku[$erpSku] ?? '', $erpSku);
            if ($chosen === null) {
                continue;
            }

            $parsed = $this->mirrorFromCandidateRow($chosen);
            if ($parsed !== null) {
                $mirrors[$erpSku] = $parsed;
            }
        }

        return $mirrors;
    }

    /**
     * @param  list<object>  $candidates
     */
    private function chooseMirrorCandidate(array $candidates, string $erpHandle, ?string $erpSku = null): ?object
    {
        if ($candidates === []) {
            return null;
        }

        if ($erpSku !== null && $erpSku !== '') {
            foreach ($candidates as $row) {
                $variantSku = is_string($row->variant_sku ?? $row->sku ?? null)
                    ? trim((string) ($row->variant_sku ?? $row->sku))
                    : '';
                if ($variantSku === $erpSku) {
                    return $row;
                }
            }
        }

        if ($erpHandle !== '') {
            foreach ($candidates as $row) {
                $shopifyHandle = is_string($row->shopify_handle ?? null) ? trim($row->shopify_handle) : '';
                if ($shopifyHandle === $erpHandle) {
                    return $row;
                }
            }
        }

        return $candidates[0];
    }

    /**
     * @return array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }|null
     */
    private function mirrorFromCandidateRow(object $row): ?array
    {
        $productGid = is_string($row->product_gid ?? null) ? trim($row->product_gid) : '';
        $variantGid = is_string($row->variant_gid ?? null) ? trim($row->variant_gid) : '';
        if ($productGid === '' || $variantGid === '') {
            return null;
        }

        $inventoryItemGid = is_string($row->inventory_item_gid ?? null) ? trim($row->inventory_item_gid) : '';

        return [
            'product_gid' => $productGid,
            'variant_gid' => $variantGid,
            'inventory_item_gid' => $inventoryItemGid !== '' ? $inventoryItemGid : null,
            'shopify_handle' => is_string($row->shopify_handle ?? null) ? trim($row->shopify_handle) : null,
            'shopify_status' => is_string($row->shopify_status ?? null) ? trim($row->shopify_status) : null,
        ];
    }
}
