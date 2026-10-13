<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\StorePreorder;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use App\Support\StorePreorders\StorePreorderStatus;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$previewPath = __DIR__.'/../docs/planning/merchant-center-launch-set-preview.csv';
$outBatch = __DIR__.'/../docs/planning/merchant-center-initial-batch.csv';
$outVendorDryRun = __DIR__.'/../docs/planning/merchant-center-vendor-dry-run.csv';
$outScope = __DIR__.'/../docs/planning/merchant-center-google-scope.md';

if (! is_readable($previewPath)) {
    fwrite(STDERR, "Missing preview CSV\n");
    exit(1);
}

/** @var MerchantCenterLaunchEligibility $eligibility */
$eligibility = app(MerchantCenterLaunchEligibility::class);

$rows = [];
$fh = fopen($previewPath, 'rb');
$headers = fgetcsv($fh);
if ($headers === false) {
    exit(1);
}
while (($data = fgetcsv($fh)) !== false) {
    $row = array_combine($headers, $data);
    if (is_array($row)) {
        $rows[] = $row;
    }
}
fclose($fh);

$candidates = array_values(array_filter($rows, static function (array $r): bool {
    return ($r['Eligible for Initial Launch'] ?? '') === 'yes'
        && ($r['Brand Ready'] ?? '') === 'yes'
        && ($r['GTIN Ready'] ?? '') === 'yes'
        && ($r['Deposit Preorder'] ?? '') === 'no'
        && ($r['Description Safe'] ?? '') === 'yes'
        && ($r['Identifier Status'] ?? '') === 'VALID GTIN PRESENT';
}));

$quotas = [
    'bandai' => 68,
    'gsc' => 10,
    'koto' => 8,
    'snaa' => 6,
    'pokemon' => 4,
    'other' => 4,
];

function bucket(array $row): string
{
    $brand = (string) ($row['Public Brand'] ?? '');
    $title = strtoupper((string) ($row['Title'] ?? ''));
    if ($brand === 'Bandai Spirits' && (str_contains($title, '30MM') || str_contains($title, '30 MINUTES'))) {
        return 'bandai_30';
    }
    if ($brand === 'Bandai Spirits' && str_contains($title, 'POKEMON')) {
        return 'pokemon';
    }
    if ($brand === 'Bandai Spirits') {
        return 'bandai';
    }
    if ($brand === 'Good Smile Company') {
        return 'gsc';
    }
    if ($brand === 'Kotobukiya') {
        return 'koto';
    }
    if ($brand === 'SNAA') {
        return 'snaa';
    }

    return 'other';
}

$selected = [];
$counts = array_fill_keys(array_keys($quotas), 0);
$counts['bandai_30'] = 0;

foreach ($candidates as $row) {
    if (count($selected) >= 100) {
        break;
    }
    $b = bucket($row);
    if ($b === 'bandai_30') {
        if ($counts['bandai_30'] >= 12) {
            continue;
        }
        $counts['bandai_30']++;
        $counts['bandai']++;
    } elseif ($b === 'bandai') {
        if ($counts['bandai'] >= $quotas['bandai']) {
            continue;
        }
        $counts['bandai']++;
    } elseif (isset($quotas[$b])) {
        if ($counts[$b] >= $quotas[$b]) {
            continue;
        }
        $counts[$b]++;
    } else {
        if ($counts['other'] >= $quotas['other']) {
            continue;
        }
        $counts['other']++;
    }
    $selected[] = $row;
}

// Fill toward 100 with remaining strict candidates (in-stock + image ready first)
if (count($selected) < 100) {
    usort($candidates, static function (array $a, array $b): int {
        $score = static fn (array $r): int => (($r['In Stock'] ?? '') === 'yes' ? 2 : 0)
            + (($r['Image Ready'] ?? '') === 'yes' ? 1 : 0);

        return $score($b) <=> $score($a);
    });
    foreach ($candidates as $row) {
        if (count($selected) >= 100) {
            break;
        }
        if (in_array($row['SKU'], array_column($selected, 'SKU'), true)) {
            continue;
        }
        $selected[] = $row;
    }
}

$openPreorderSkus = StorePreorder::query()
    ->where('status', '=', StorePreorderStatus::OPEN)
    ->join('products', 'products.id', '=', 'store_preorders.product_id')
    ->pluck('products.sku')
    ->all();

$batchHeaders = [
    'SKU', 'Handle', 'Title', 'Resolved Public Brand', 'Current Shopify Vendor', 'Proposed Shopify Vendor',
    'GTIN', 'Price', 'In Stock', 'Description Safe', 'Preorder', 'Google Scope Intended', 'Initial Launch', 'Notes',
];

$batchFp = fopen($outBatch, 'wb');
$vendorFp = fopen($outVendorDryRun, 'wb');
fputcsv($batchFp, $batchHeaders);
fputcsv($vendorFp, [
    'SKU', 'Handle', 'Current Shopify Vendor', 'ERP Manufacturer', 'Resolved Public Brand', 'Proposed Shopify Vendor',
    'GTIN', 'Price', 'Inventory', 'Reason Included',
]);

$selectedSkus = [];
foreach ($selected as $row) {
    $sku = (string) $row['SKU'];
    $selectedSkus[$sku] = true;
    $product = Product::query()->where('sku', '=', $sku)->first();
    $erpManufacturer = $product?->manufacturer ?? $row['ERP Manufacturer'] ?? '';
    $resolved = $product ? $eligibility->resolvedPublicBrand($product) : ($row['Public Brand'] ?? '');
    $proposed = $resolved;
    $preorder = in_array($sku, $openPreorderSkus, true) ? 'yes' : 'no';
    $notes = bucket($row);
    if ($preorder === 'yes') {
        $notes .= '; BLOCKED-open-preorder';
    }

    fputcsv($batchFp, [
        $sku,
        $row['Handle'] ?? '',
        $row['Title'] ?? '',
        $resolved,
        $row['Current Shopify Vendor'] ?? '',
        $proposed,
        $row['GTIN'] ?? '',
        $row['Price'] ?? '',
        $row['In Stock'] ?? '',
        $row['Description Safe'] ?? '',
        $preorder,
        in_array($sku, $openPreorderSkus, true) ? 'exclude' : 'allowlist-publish-on-connect',
        in_array($sku, $openPreorderSkus, true) ? 'no' : 'yes',
        $notes,
    ]);

    fputcsv($vendorFp, [
        $sku,
        $row['Handle'] ?? '',
        $row['Current Shopify Vendor'] ?? '',
        $erpManufacturer,
        $resolved,
        $proposed,
        $row['GTIN'] ?? '',
        $row['Price'] ?? '',
        $row['In Stock'] ?? '',
        'Initial Google free-listings batch — high-confidence brand + GTIN',
    ]);
}
fclose($batchFp);
fclose($vendorFp);

$allPublished = count($rows);
$excludedCatalog = $allPublished - count($selected);

$scope = <<<'MD'
# Google & YouTube scope control (Operation V Studio)

**Date:** 2026-10-09  
**Merchant Center connected:** NO  
**Product sync enabled:** NO  

## How Shopify decides what Google receives

Google & YouTube uses the **Google & YouTube publication** (`gid://shopify/Publication/383443435601`, name **Google & YouTube**).

Only products **published to that publication** are eligible for Merchant Center / free listings sync. This is **not** the same as Online Store visibility alone.

Shopify app setting (owner audit CSV): **Automatic sync** is configured but **inactive** until Merchant Center connects; **`autoPublish` = false** on the Google publication (verified via Admin GraphQL 2026-10-09).

## ERP behavior (fail-closed allowlist)

| Path | Google publication |
| --- | --- |
| `ShopifyPublishProductToAllChannelsService` (ERP push) | **Excluded** — `config/merchant_center.php` removes **Google & YouTube** from auto-publish list |
| `ShopifyGooglePublicationAllowlistService` | **Explicit only** — publishes named product GIDs to Google publication when operator approves connect |

**Pre-connection allowlist:** YES — mechanism exists in code; MC remains disconnected.

**Caveat:** Some products may already be on the Google publication from prior manual/channel actions (sample query returned products). Before first sync, run a one-time **unpublish non-batch** cleanup on the Google publication, then allowlist-publish **only** `merchant-center-initial-batch.csv` SKUs.

## Initial batch

| | Count |
| --- | ---: |
| Selected initial launch SKUs | {batchCount} |
| Remaining published catalog excluded from Google scope (by default) | {excludedCatalog} |

## Shipping / 0 kg

**Classification:** **NEEDS MC POST-CONNECTION VERIFICATION** (likely **NON-BLOCKER**)

OPV checkout uses **fixed/threshold shipping** (see `/pages/pickup-and-shipping`). Shopify variant weights in mirror are often **0** because ERP pushes do not set weight. Google & YouTube is configured to **import Shopify shipping settings** (owner audit). Confirm displayed shipping in MC after connect; do **not** mass-edit weights in this checkpoint.

MD;

$scope = str_replace(['{batchCount}', '{excludedCatalog}'], [(string) count($selected), (string) $excludedCatalog], $scope);
file_put_contents($outScope, $scope);

echo 'Initial batch: '.count($selected).PHP_EOL;
echo 'Open preorder skus in batch (must be 0): '.count(array_filter($selected, static fn ($r) => in_array($r['SKU'], $openPreorderSkus, true))).PHP_EOL;
echo "Wrote {$outBatch}\n";
