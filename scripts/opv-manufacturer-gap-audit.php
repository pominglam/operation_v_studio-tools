<?php

declare(strict_types=1);

use App\Models\Product;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;
use App\Support\Products\ProductManufacturerNormalizer;
use App\Support\Shopify\ShopifyPublicManufacturerResolver;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @var ShopifyProductMirrorBySkuResolver $mirrorResolver */
$mirrorResolver = $app->make(ShopifyProductMirrorBySkuResolver::class);

$vendorByGid = DB::table('shopify_products')
    ->pluck('vendor', 'gid')
    ->mapWithKeys(static fn ($v, $gid) => [(string) $gid => is_string($v) ? trim($v) : ''])
    ->all();

$initialBatchSkus = [];
$batchPath = base_path('docs/planning/merchant-center-initial-batch.csv');
if (is_readable($batchPath)) {
    $fh = fopen($batchPath, 'rb');
    if ($fh !== false) {
        $header = fgetcsv($fh);
        while (($row = fgetcsv($fh)) !== false) {
            $initialBatchSkus[trim((string) ($row[0] ?? ''))] = true;
        }
        fclose($fh);
    }
}

$unresolved = [];
$resolvedCount = 0;

Product::query()
    ->orderBy('id')
    ->chunkById(250, function ($products) use (&$unresolved, &$resolvedCount, $mirrorResolver, $vendorByGid, $initialBatchSkus): void {
        $skus = $products->pluck('sku')->map(static fn ($s) => (string) $s)->all();
        $mirrors = $mirrorResolver->resolveMany($skus);

        foreach ($products as $product) {
            if (! $product instanceof Product) {
                continue;
            }

            $raw = is_string($product->manufacturer) ? trim($product->manufacturer) : '';
            $normalized = ShopifyPublicManufacturerResolver::forProduct($product);
            if ($normalized !== null) {
                $resolvedCount++;

                continue;
            }

            $sku = (string) $product->sku;
            $mirror = $mirrors[$sku] ?? null;
            $shopifyGid = is_array($mirror) ? $mirror['product_gid'] : null;
            $mirrorVendor = $shopifyGid !== null ? ($vendorByGid[$shopifyGid] ?? null) : null;
            if ($mirrorVendor === '') {
                $mirrorVendor = null;
            }

            $unresolved[] = [
                'erp_product_id' => (int) $product->id,
                'shopify_product_gid' => $shopifyGid,
                'sku' => $sku,
                'title' => (string) $product->description,
                'archived_at' => $product->archived_at?->toIso8601String(),
                'published_on_shopify' => (bool) $product->published_on_shopify,
                'available_qty' => (int) ($product->available_qty ?? 0),
                'type' => $product->type,
                'department' => $product->department,
                'brand_legacy' => $product->brand,
                'product_line' => $product->product_line,
                'subline' => $product->subline,
                'supplier_vendor' => $product->vendor,
                'barcode' => $product->barcode,
                'manufacturer_raw' => $raw !== '' ? $raw : null,
                'mirror_vendor' => $mirrorVendor,
                'in_gmc_initial_batch' => isset($initialBatchSkus[$sku]),
                'unresolved_reason' => $raw === '' ? 'missing_raw' : 'normalizer_rejected',
            ];
        }
    });

$priority = [
    'A_active_published_model_kits' => 0,
    'B_active_published_tools' => 0,
    'C_sold_out_published' => 0,
    'D_archived_or_unpublished' => 0,
];

foreach ($unresolved as &$row) {
    $dept = is_string($row['department']) ? strtolower($row['department']) : '';
    $published = $row['published_on_shopify'] === true;
    $archived = $row['archived_at'] !== null;
    $qty = (int) $row['available_qty'];
    $isMk = str_contains($dept, 'model');

    if ($archived || ! $published) {
        $row['priority_segment'] = 'D';
        $priority['D_archived_or_unpublished']++;
    } elseif ($qty <= 0) {
        $row['priority_segment'] = 'C';
        $priority['C_sold_out_published']++;
    } elseif ($isMk) {
        $row['priority_segment'] = 'A';
        $priority['A_active_published_model_kits']++;
    } else {
        $row['priority_segment'] = 'B';
        $priority['B_active_published_tools']++;
    }
}
unset($row);

// Sibling evidence: same product_line + subline + department
/** @var array<string, list<string>> $lineManufacturers */
$lineManufacturers = [];
Product::query()
    ->whereNotNull('manufacturer')
    ->where('manufacturer', '!=', '')
    ->select(['id', 'product_line', 'subline', 'department', 'manufacturer'])
    ->chunkById(500, function ($products) use (&$lineManufacturers): void {
        foreach ($products as $p) {
            if (! $p instanceof Product) {
                continue;
            }
            $norm = ProductManufacturerNormalizer::normalize(is_string($p->manufacturer) ? $p->manufacturer : null);
            if ($norm === null) {
                continue;
            }
            $key = strtolower(trim((string) ($p->department ?? '')).'|'.trim((string) ($p->product_line ?? '')).'|'.trim((string) ($p->subline ?? '')));
            if ($key === '||') {
                continue;
            }
            $lineManufacturers[$key] ??= [];
            $lineManufacturers[$key][$norm] = ($lineManufacturers[$key][$norm] ?? 0) + 1;
        }
    });

$confidence = ['high' => [], 'medium' => [], 'unknown' => []];
$highGroups = [];

foreach ($unresolved as &$row) {
    $key = strtolower(trim((string) ($row['department'] ?? '')).'|'.trim((string) ($row['product_line'] ?? '')).'|'.trim((string) ($row['subline'] ?? '')));
    $siblings = $lineManufacturers[$key] ?? [];
    $totalSiblings = array_sum($siblings);
    arsort($siblings);
    $topMfg = array_key_first($siblings);
    $topCount = $topMfg !== null ? (int) ($siblings[$topMfg] ?? 0) : 0;

    $proposal = null;
    $tier = 'unknown';
    $evidence = '';

    if ($row['unresolved_reason'] === 'normalizer_rejected' && $row['manufacturer_raw'] !== null) {
        $tier = 'medium';
        $evidence = 'Raw manufacturer present but not in ProductManufacturerNormalizer allowlist: '.$row['manufacturer_raw'];
    } elseif ($totalSiblings >= 5 && $topCount === $totalSiblings && $topMfg !== null) {
        $tier = 'high';
        $proposal = $topMfg;
        $evidence = "All {$totalSiblings} verified siblings in same department/product_line/subline use {$topMfg}";
    } elseif ($totalSiblings >= 10 && $topMfg !== null && $topCount / $totalSiblings >= 0.95) {
        $tier = 'high';
        $proposal = $topMfg;
        $evidence = "{$topCount}/{$totalSiblings} siblings use {$topMfg} (≥95%)";
    } elseif ($totalSiblings >= 3 && $topMfg !== null && $topCount / $totalSiblings >= 0.8) {
        $tier = 'medium';
        $proposal = $topMfg;
        $evidence = "{$topCount}/{$totalSiblings} siblings use {$topMfg} (≥80%, review outliers)";
    } else {
        $evidence = $totalSiblings > 0
            ? 'Sibling line mixed or too few verified peers ('.$totalSiblings.' with manufacturer)'
            : 'No verified sibling line cluster';
    }

    $row['confidence'] = $tier;
    $row['proposed_manufacturer'] = $proposal;
    $row['evidence'] = $evidence;

    $confidence[$tier][] = $row['sku'];

    if ($tier === 'high' && $proposal !== null) {
        $groupKey = $proposal.'|'.$key;
        $highGroups[$groupKey] ??= [
            'manufacturer' => $proposal,
            'product_line_key' => $key,
            'count' => 0,
            'evidence' => $evidence,
            'example_skus' => [],
        ];
        $highGroups[$groupKey]['count']++;
        if (count($highGroups[$groupKey]['example_skus']) < 5) {
            $highGroups[$groupKey]['example_skus'][] = $row['sku'];
        }
    }
}
unset($row);

$ovsLiveSchemaProxy = 0;
foreach ($unresolved as $row) {
    if ($row['published_on_shopify'] && $row['shopify_product_gid'] !== null) {
        if ($row['mirror_vendor'] === 'Operation V Studio' || $row['mirror_vendor'] === null) {
            $ovsLiveSchemaProxy++;
        }
    }
}

$gmcInBatchUnresolved = count(array_filter($unresolved, static fn (array $r): bool => $r['in_gmc_initial_batch']));

usort($highGroups, static fn ($a, $b) => $b['count'] <=> $a['count']);

$out = [
    'generated_at' => now()->toIso8601String(),
    'resolved_total' => $resolvedCount,
    'unresolved_total' => count($unresolved),
    'priority_segments' => $priority,
    'confidence_counts' => [
        'high' => count($confidence['high']),
        'medium' => count($confidence['medium']),
        'unknown' => count($confidence['unknown']),
    ],
    'gmc_initial_batch_unresolved' => $gmcInBatchUnresolved,
    'published_unresolved_mirror_ovs_or_null' => $ovsLiveSchemaProxy,
    'high_confidence_groups' => array_values($highGroups),
    'unresolved' => $unresolved,
];

$path = storage_path('app/opv-manufacturer-gap-audit.json');
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode([
    'written' => $path,
    'unresolved_total' => count($unresolved),
    'priority' => $priority,
    'confidence_counts' => [
        'high' => count($confidence['high']),
        'medium' => count($confidence['medium']),
        'unknown' => count($confidence['unknown']),
    ],
    'high_group_count' => count($highGroups),
], JSON_PRETTY_PRINT);
