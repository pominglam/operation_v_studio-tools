<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

use App\Models\Product;

/**
 * Suggests ERP SKU for Gaahleri vendor line SKUs (manual review — not auto-applied on import).
 *
 * @phpstan-type GaahleriMatch array{
 *   vendor_sku: string,
 *   description: string,
 *   erp_sku: string|null,
 *   match_kind: 'model_code'|'vendor_sku'|'none',
 *   note: string
 * }
 */
final class GaahleriProformaProductMatcher
{
    /** @var array<string, string> Gaahleri numeric SKU → ERP SKU (manual overrides). */
    private const VENDOR_SKU_TO_ERP = [
        '40133' => 'GHAD-39',
    ];

    public function resolveImportSku(string $vendorSku, string $description): string
    {
        $override = self::VENDOR_SKU_TO_ERP[$vendorSku] ?? null;
        if (is_string($override) && $override !== '') {
            return $override;
        }

        $suggestion = $this->suggest($vendorSku, $description);
        if ($suggestion['erp_sku'] !== null && $suggestion['erp_sku'] !== '') {
            return $suggestion['erp_sku'];
        }

        $modelCode = $this->extractModelCode($description);
        if ($modelCode !== null) {
            return $modelCode;
        }

        return $vendorSku;
    }

    /**
     * @return GaahleriMatch
     */
    public function suggest(string $vendorSku, string $description): array
    {
        $override = self::VENDOR_SKU_TO_ERP[$vendorSku] ?? null;
        if (is_string($override) && $override !== '') {
            $product = Product::query()->where('sku', $override)->first();
            if ($product instanceof Product) {
                return [
                    'vendor_sku' => $vendorSku,
                    'description' => $description,
                    'erp_sku' => $override,
                    'match_kind' => 'model_code',
                    'note' => 'Mapped Gaahleri SKU '.$vendorSku.' → ERP '.$override.'.',
                ];
            }
        }

        $modelCode = $this->extractModelCode($description);
        if ($modelCode !== null) {
            $byModel = Product::query()->where('sku', $modelCode)->first();
            if ($byModel instanceof Product) {
                return [
                    'vendor_sku' => $vendorSku,
                    'description' => $description,
                    'erp_sku' => (string) $byModel->sku,
                    'match_kind' => 'model_code',
                    'note' => 'Existing ERP row matched by model code in description.',
                ];
            }
        }

        $byVendorSku = Product::query()->where('sku', $vendorSku)->first();
        if ($byVendorSku instanceof Product) {
            return [
                'vendor_sku' => $vendorSku,
                'description' => $description,
                'erp_sku' => (string) $byVendorSku->sku,
                'match_kind' => 'vendor_sku',
                'note' => 'ERP SKU equals Gaahleri numeric SKU.',
            ];
        }

        $suggested = $modelCode ?? $vendorSku;

        return [
            'vendor_sku' => $vendorSku,
            'description' => $description,
            'erp_sku' => null,
            'match_kind' => 'none',
            'note' => 'No match — consider ERP SKU '.$suggested.' (vendor line '.$vendorSku.').',
        ];
    }

    private function extractModelCode(string $description): ?string
    {
        if (preg_match('/\b(GH[A-Z]{1,10}-\d+[A-Z0-9]*)\b/i', $description, $m) !== 1) {
            return null;
        }

        return strtoupper((string) $m[1]);
    }
}
