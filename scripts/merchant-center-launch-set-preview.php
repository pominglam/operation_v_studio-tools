<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\ProductExternalContent;
use App\Models\StorePreorder;
use App\Services\Products\ShopifyContentExportService;
use App\Services\StorePreorders\StorePreorderShopifyPushOverride;
use App\Support\Products\AgentTestSkuGuard;
use App\Support\Shopify\ShopifyPublicManufacturerResolver;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$outCsv = realpath(__DIR__.'/../docs/planning').DIRECTORY_SEPARATOR.'merchant-center-launch-set-preview.csv';
$outMd = realpath(__DIR__.'/../docs/planning').DIRECTORY_SEPARATOR.'merchant-center-launch-set-summary.md';

/** @var ShopifyContentExportService $contentExport */
$contentExport = app(ShopifyContentExportService::class);

$preferredManufacturers = [
    'Bandai Spirits', 'Good Smile Company', 'Kotobukiya', 'SNAA', 'Dspiae',
    'Wave', 'Hasegawa', 'MegaHouse', 'Tamashii Nations', 'Kadokawa',
];

$openPreorderProductIds = StorePreorder::query()
    ->where('status', '=', StorePreorderStatus::OPEN)
    ->pluck('product_id')
    ->map(static fn ($id): int => (int) $id)
    ->all();
$openPreorderSet = array_fill_keys($openPreorderProductIds, true);

$rows = [];
$stats = [
    'evaluated' => 0,
    'launch_ready' => 0,
    'deposit_excluded' => 0,
    'brand_ambiguous_excluded' => 0,
    'gtin_valid' => 0,
    'mpn_verified_no_gtin' => 0,
    'identifier_incomplete' => 0,
    'description_failures' => 0,
    'shipping_concerns' => 0,
    'tools_excluded' => 0,
    'not_published' => 0,
    'not_in_stock' => 0,
    'no_image' => 0,
];

$products = Product::query()
    ->whereNull('archived_at')
    ->where('published_on_shopify', '=', true)
    ->orderBy('sku')
    ->get();

foreach ($products as $product) {
    if (AgentTestSkuGuard::isAgentTestSku((string) $product->sku, (string) $product->description)) {
        continue;
    }

    $stats['evaluated']++;

    $shopify = DB::table('shopify_products as sp')
        ->leftJoin('shopify_product_variants as sv', 'sv.product_gid', '=', 'sp.gid')
        ->where('sv.sku', '=', $product->sku)
        ->select([
            'sp.handle',
            'sp.title',
            'sp.status',
            'sp.vendor',
            'sp.payload_json as product_payload',
            'sv.barcode',
            'sv.inventory_quantity',
            'sv.payload_json as variant_payload',
        ])
        ->first();

    $shopifyPrice = extractVariantPrice($shopify?->variant_payload);
    $shopifyWeightKg = extractVariantWeightKg($shopify?->variant_payload);
    $tags = extractProductTags($shopify?->product_payload);

    $erpManufacturer = is_string($product->manufacturer) ? trim($product->manufacturer) : '';
    $publicBrand = ShopifyPublicManufacturerResolver::forProduct($product);
    $shopifyVendor = is_string($shopify?->vendor) ? trim($shopify->vendor) : '';

    $sellingRow = DB::table('product_selling_prices')
        ->where('product_id', '=', $product->id)
        ->orderByDesc('id')
        ->first();
    $catalogPrice = $sellingRow !== null ? (string) $sellingRow->selling_price : '';

    $depositPreorder = isDepositPreorder(
        (int) $product->id,
        $openPreorderSet,
        $tags,
        $shopifyPrice,
        $catalogPrice,
    );

    if ($depositPreorder) {
        $stats['deposit_excluded']++;
    }

    $isTools = strtolower((string) $product->main_type) === 'tools'
        || str_contains(strtolower((string) ($product->department ?? '')), 'tool');

    if ($isTools) {
        $stats['tools_excluded']++;
    }

    $inStock = (int) ($product->available_qty ?? 0) > 0
        && (int) ($shopify?->inventory_quantity ?? 0) > 0;

    if (! $inStock) {
        $stats['not_in_stock']++;
    }

    $imageReady = hasPrimaryImage($product, $shopify?->product_payload);
    if (! $imageReady) {
        $stats['no_image']++;
    }

    $barcode = is_string($shopify?->barcode) && trim($shopify->barcode) !== ''
        ? trim((string) $shopify->barcode)
        : (is_string($product->barcode) ? trim($product->barcode) : '');

    [$identifierStatus, $gtinReady, $mpn] = classifyIdentifier($barcode, (string) $product->sku);

    if ($identifierStatus === 'VALID GTIN PRESENT') {
        $stats['gtin_valid']++;
    } elseif ($identifierStatus === 'NO GTIN + VERIFIED TRUE MPN') {
        $stats['mpn_verified_no_gtin']++;
    } else {
        $stats['identifier_incomplete']++;
    }

    $descriptionSafe = descriptionPassesSafety($product, $contentExport);
    if (! $descriptionSafe) {
        $stats['description_failures']++;
    }

    $brandReady = $publicBrand !== null && in_array($publicBrand, $preferredManufacturers, true);
    $brandAmbiguous = $publicBrand === null;

    if ($brandAmbiguous) {
        $stats['brand_ambiguous_excluded']++;
    }

    $shippingConcern = $shopifyWeightKg === 0.0 ? 'Zero weight on Shopify variant (OPV checkout may not be weight-based; Google shipping import may need review)' : '';

    if ($shippingConcern !== '') {
        $stats['shipping_concerns']++;
    }

    $exclusionReasons = [];
    if ($depositPreorder) {
        $exclusionReasons[] = 'Open OPV store preorder (deposit Shopify price)';
    }
    if ($isTools) {
        $exclusionReasons[] = 'Tools/supplies (deferred for initial launch)';
    }
    if ($brandAmbiguous) {
        $exclusionReasons[] = 'Manufacturer not in approved public-brand map';
    }
    if (! $descriptionSafe) {
        $exclusionReasons[] = 'Description safety check failed';
    }
    if (! $inStock) {
        $exclusionReasons[] = 'Not in stock on ERP/Shopify mirror';
    }
    if (! $imageReady) {
        $exclusionReasons[] = 'Missing primary image';
    }
    if ($shopify === null || strtolower((string) ($shopify->status ?? '')) !== 'active') {
        $exclusionReasons[] = 'Not ACTIVE on Shopify mirror';
        $stats['not_published']++;
    }
    if ($identifierStatus === 'INTERNAL SKU ONLY' || $identifierStatus === 'NO GTIN / NO VERIFIED MPN') {
        $exclusionReasons[] = $identifierStatus;
    }

    $eligible = $exclusionReasons === [];

    if ($eligible) {
        $stats['launch_ready']++;
    }

    $rows[] = [
        'SKU' => (string) $product->sku,
        'Handle' => (string) ($shopify?->handle ?? $product->handle ?? ''),
        'Title' => (string) ($shopify?->title ?? $product->description),
        'ERP Manufacturer' => $erpManufacturer,
        'Public Brand' => (string) ($publicBrand ?? ''),
        'Current Shopify Vendor' => $shopifyVendor,
        'Brand Ready' => $brandReady ? 'yes' : 'no',
        'GTIN' => $barcode,
        'GTIN Ready' => $gtinReady ? 'yes' : 'no',
        'MPN' => $mpn,
        'Identifier Status' => $identifierStatus,
        'Price' => $shopifyPrice !== null ? number_format($shopifyPrice, 2, '.', '') : $catalogPrice,
        'Deposit Preorder' => $depositPreorder ? 'yes' : 'no',
        'In Stock' => $inStock ? 'yes' : 'no',
        'Image Ready' => $imageReady ? 'yes' : 'no',
        'Description Safe' => $descriptionSafe ? 'yes' : 'no',
        'Shipping Concern' => $shippingConcern,
        'Eligible for Initial Launch' => $eligible ? 'yes' : 'no',
        'Exclusion Reason' => implode('; ', $exclusionReasons),
        '_score' => launchScore($publicBrand, $identifierStatus, $preferredManufacturers),
    ];
}

usort($rows, static fn (array $a, array $b): int => $b['_score'] <=> $a['_score'] ?: strcmp($a['SKU'], $b['SKU']));

$launchSet = array_values(array_filter($rows, static fn (array $r): bool => $r['Eligible for Initial Launch'] === 'yes'));
$launchSet = array_slice($launchSet, 0, 150);

$fp = fopen($outCsv, 'wb');
if ($fp === false) {
    fwrite(STDERR, "Cannot write CSV\n");
    exit(1);
}

$headers = [
    'SKU', 'Handle', 'Title', 'ERP Manufacturer', 'Public Brand', 'Current Shopify Vendor',
    'Brand Ready', 'GTIN', 'GTIN Ready', 'MPN', 'Identifier Status', 'Price', 'Deposit Preorder',
    'In Stock', 'Image Ready', 'Description Safe', 'Shipping Concern', 'Eligible for Initial Launch', 'Exclusion Reason',
];
fputcsv($fp, $headers);
foreach ($rows as $row) {
    unset($row['_score']);
    fputcsv($fp, array_map(static fn (string $h) => $row[$h] ?? '', $headers));
}
fclose($fp);

$depositSamples = array_slice(array_filter($rows, static fn ($r) => $r['Deposit Preorder'] === 'yes'), 0, 8);

$md = buildSummaryMd($stats, $launchSet, $depositSamples, count($openPreorderProductIds));

file_put_contents($outMd, $md);

echo "Wrote {$outCsv}\n";
echo "Wrote {$outMd}\n";
echo json_encode($stats, JSON_PRETTY_PRINT).PHP_EOL;

function isDepositPreorder(int $productId, array $openPreorderSet, array $tags, ?float $shopifyPrice, string $catalogPrice): bool
{
    if (isset($openPreorderSet[$productId])) {
        return true;
    }

    if (! in_array('sp:store-preorder', $tags, true)) {
        return false;
    }

    $offer = StorePreorder::query()->where('product_id', '=', $productId)->orderByDesc('id')->first();
    if (! $offer instanceof StorePreorder) {
        return false;
    }

    $override = new StorePreorderShopifyPushOverride($offer);
    $deposit = (float) $override->price();
    $full = (float) $override->fullPrice();

    if ($shopifyPrice !== null && abs($shopifyPrice - $deposit) < 0.02 && $full > $deposit + 0.02) {
        return true;
    }

    if ($shopifyPrice !== null && $catalogPrice !== '' && abs((float) $catalogPrice - $full) < 0.02) {
        return abs($shopifyPrice - $deposit) < 0.02;
    }

    return false;
}

/** @return list<string> */
function extractProductTags(?string $payloadJson): array
{
    if (! is_string($payloadJson) || $payloadJson === '') {
        return [];
    }
    /** @var array<string, mixed>|null $payload */
    $payload = json_decode($payloadJson, true);
    if (! is_array($payload)) {
        return [];
    }
    $tags = $payload['tags'] ?? [];
    if (is_string($tags)) {
        return array_values(array_filter(array_map('trim', explode(',', $tags))));
    }

    return is_array($tags) ? array_map('strval', $tags) : [];
}

function extractVariantPrice(?string $payloadJson): ?float
{
    if (! is_string($payloadJson) || $payloadJson === '') {
        return null;
    }
    /** @var array<string, mixed>|null $payload */
    $payload = json_decode($payloadJson, true);
    if (! is_array($payload)) {
        return null;
    }
    $price = $payload['price'] ?? null;
    if (is_string($price) || is_numeric($price)) {
        return (float) $price;
    }

    return null;
}

function extractVariantWeightKg(?string $payloadJson): float
{
    if (! is_string($payloadJson) || $payloadJson === '') {
        return 0.0;
    }
    /** @var array<string, mixed>|null $payload */
    $payload = json_decode($payloadJson, true);
    if (! is_array($payload)) {
        return 0.0;
    }
    $grams = $payload['weight'] ?? $payload['grams'] ?? null;
    if (is_numeric($grams)) {
        return round(((float) $grams) / 1000, 3);
    }

    return 0.0;
}

function hasPrimaryImage(Product $product, ?string $productPayload): bool
{
    if (is_string($productPayload) && $productPayload !== '') {
        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($productPayload, true);
        $image = $payload['featuredImage']['url'] ?? $payload['featured_image']['src'] ?? null;
        if (is_string($image) && $image !== '') {
            return true;
        }
    }

    return DB::table('product_external_assets')
        ->where('product_id', '=', $product->id)
        ->exists();
}

function classifyIdentifier(string $barcode, string $sku): array
{
    $mpn = '';
    if ($barcode !== '' && isValidGtin($barcode)) {
        return ['VALID GTIN PRESENT', true, $mpn];
    }

    if (str_starts_with(strtoupper($sku), 'JS-')) {
        return ['INTERNAL SKU ONLY', false, $mpn];
    }

    return ['NO GTIN / NO VERIFIED MPN', false, $mpn];
}

function isValidGtin(string $value): bool
{
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (! in_array(strlen($digits), [8, 12, 13, 14], true)) {
        return false;
    }

    $check = (int) substr($digits, -1);
    $body = substr($digits, 0, -1);
    $sum = 0;
    $reverse = strrev($body);
    for ($i = 0, $len = strlen($reverse); $i < $len; $i++) {
        $n = (int) $reverse[$i];
        $sum += ($i % 2 === 0) ? $n * 3 : $n;
    }
    $calc = (10 - ($sum % 10)) % 10;

    return $calc === $check;
}

function descriptionPassesSafety(Product $product, ShopifyContentExportService $contentExport): bool
{
    $product->loadMissing(['externalContents', 'hljExternalContent', 'plamodExternalContent']);
    $html = $contentExport->bodyHtmlForProduct($product);
    if (trim(strip_tags($html)) === '') {
        return false;
    }

    $rawSources = ProductExternalContent::query()
        ->where('product_id', '=', $product->id)
        ->pluck('description_html')
        ->filter(static fn ($v) => is_string($v) && trim($v) !== '');

    foreach ($rawSources as $raw) {
        if (preg_match('/plamod\.com\/retailer|hlj\.com|hobbylinkjapan|fuwa\s+fuwa\s+land/i', (string) $raw)) {
            // Sanitized export must not retain competitor CTAs
            if (preg_match('/plamod\.com\/retailer|hlj\.com|hobbylinkjapan|fuwa\s+fuwa\s+land/i', $html)) {
                return false;
            }
        }
    }

    if (preg_match('/<script|supplier_account|INTERNAL|PO-PRIVATE/i', $html)) {
        return false;
    }

    return true;
}

function launchScore(?string $publicBrand, string $identifierStatus, array $preferred): int
{
    $score = 0;
    if ($publicBrand !== null && in_array($publicBrand, $preferred, true)) {
        $score += 40;
    }
    if ($identifierStatus === 'VALID GTIN PRESENT') {
        $score += 35;
    }
    if ($publicBrand === 'Bandai Spirits') {
        $score += 15;
    }

    return $score;
}

/** @param list<array<string, string>> $launchSet */
function buildSummaryMd(array $stats, array $launchSet, array $depositSamples, int $openPreorderCount): string
{
    $launchSkus = array_slice(array_column($launchSet, 'SKU'), 0, 20);
    $depositSampleLines = array_map(
        static fn (array $r): string => '- `'.$r['SKU'].'` / '.$r['Handle'],
        $depositSamples,
    );

    $depositBlock = bullet(implode("\n", $depositSampleLines));
    $launchBlock = bullet(implode("\n", array_map(static fn (string $s): string => '- `'.$s.'`', $launchSkus)));

    return <<<MD
# Merchant Center controlled launch set — preview

**Date:** 2026-10-09  
**Status:** Read-only catalog preparation — no Merchant Center connection, no Google sync, no product mutations.

## Launch strategy

Initial free-listings scope targets **~50–150** straightforward **in-stock, full-price** model kits (Bandai Spirits / 30MM / Pokémon / GSC / Kotobukiya class), excluding deposit store preorders, tools/chemicals, and ambiguous brands.

## Deposit preorder exclusion (deterministic)

**Signal (primary):** ERP `store_preorders.status = open` for `product_id` → Shopify variant price is pushed as **deposit only** via `StorePreorderShopifyPushOverride::price()` (deposit % × `selling_price_cad`), not full sell price.

**Signal (secondary):** Shopify product tag `sp:store-preorder` **and** mirrored variant price within **$0.02** of computed deposit while full price is higher.

Does **not** rely on title `(PO)` suffix alone.

- **Active open store-preorder product count:** {$openPreorderCount}
- **Sample excluded SKUs/handles:**
{$depositBlock}

## Brand publication architecture

- **ERP source of truth:** `products.manufacturer` → `ShopifyPublicManufacturerResolver` / `ProductManufacturerNormalizer` (explicit alias map only).
- **Shopify Vendor today:** mirrored on `shopify_products.vendor`; **not** set by ERP push (`ShopifyProductPublicationContract` blocks native `vendor` key).
- **Google & YouTube channel:** uses **Shopify Vendor as brand** unless a separate Google channel metafield is populated (no `google`-namespace product metafields observed in ERP contract yet).

**Recommendation:** **Option B (controlled Vendor correction from approved public-brand map)** for the launch SKU batch, after adding `vendor` to the publication contract — unless Merchant Center app exposes a reliable per-product Google brand metafield (verify in Shopify Admin during connect phase). Do **not** bulk-update Vendor in this checkpoint.

## GTIN / identifiers

Classification in CSV: VALID GTIN / NO VERIFIED MPN / INTERNAL SKU ONLY.

MPN is **not** auto-filled from SKU. `JS-*` SKUs are internal-only.

## Outputs

- `merchant-center-launch-set-preview.csv` — full evaluated catalog with eligibility columns
- Top-scored **launch-ready** rows capped at **150** for human review (see counts below)

## Counts

| Metric | Count |
| --- | ---: |
| Products evaluated (published ERP, non-test) | {$stats['evaluated']} |
| **Launch-ready (all gates pass)** | **{$stats['launch_ready']}** |
| Excluded — deposit preorder | {$stats['deposit_excluded']} |
| Excluded — brand ambiguous (no normalizer match) | {$stats['brand_ambiguous_excluded']} |
| Valid GTIN (any evaluated row) | {$stats['gtin_valid']} |
| Verified MPN without GTIN | {$stats['mpn_verified_no_gtin']} |
| Identifier incomplete / internal SKU | {$stats['identifier_incomplete']} |
| Description safety failures | {$stats['description_failures']} |
| Shipping weight concern (0 kg on mirror) | {$stats['shipping_concerns']} |
| Tools/supplies deferred | {$stats['tools_excluded']} |
| Not in stock | {$stats['not_in_stock']} |
| Missing image | {$stats['no_image']} |

## Sample launch-ready SKUs (first 20 by score)

{$launchBlock}

## Production changes

**NONE**

MD;
}

function bullet(string $body): string
{
    return $body !== '' ? $body : '- (none)';
}
