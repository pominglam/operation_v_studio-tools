<?php

declare(strict_types=1);

/**
 * Dry-run Google Merchant Center primary feed for the approved initial batch only.
 * Writes docs/planning/merchant-center-direct-feed-preview.xml and prints field-gap JSON.
 */

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\Product;
use App\Services\Products\ShopifyContentExportService;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;
use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use Illuminate\Support\Facades\File;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$baseUrl = rtrim((string) config('storefront_classification.storefront_base_url', 'https://operationvstudio.com'), '/');
$batchPath = base_path('docs/planning/merchant-center-initial-batch.csv');
$outXml = base_path('docs/planning/merchant-center-direct-feed-preview.xml');

/** @var MerchantCenterInitialBatchLoader $loader */
$loader = app(MerchantCenterInitialBatchLoader::class);
$batch = $loader->loadValidated($batchPath);

/** @var MerchantCenterLaunchEligibility $eligibility */
$eligibility = app(MerchantCenterLaunchEligibility::class);
/** @var ShopifyContentExportService $contentExport */
$contentExport = app(ShopifyContentExportService::class);
/** @var ShopifyAdminGraphQlClientInterface $graphql */
$graphql = app(ShopifyAdminGraphQlClientInterface::class);
/** @var ShopifyProductMirrorBySkuResolver $mirrorResolver */
$mirrorResolver = app(ShopifyProductMirrorBySkuResolver::class);

$feedQuery = <<<'GQL'
query MerchantCenterFeedRow($id: ID!) {
  product(id: $id) {
    id
    title
    handle
    vendor
    tags
    featuredMedia {
      preview {
        image {
          url
        }
      }
    }
    variants(first: 1) {
      nodes {
        sku
        price
        barcode
        inventoryQuantity
      }
    }
  }
}
GQL;

$gaps = [];
$items = [];

foreach ($batch as $row) {
    $sku = $row['sku'];
    $product = Product::query()->where('sku', '=', $sku)->first();
    if (! $product instanceof Product) {
        $gaps[] = ['sku' => $sku, 'issue' => 'missing_erp_product'];

        continue;
    }

    $mirror = $mirrorResolver->resolve($sku);
    $shopifyRow = null;
    if ($mirror !== null) {
        $response = $graphql->query($feedQuery, ['id' => $mirror['product_gid']]);
        $shopifyRow = is_array($response['data']['product'] ?? null) ? $response['data']['product'] : null;
    }

    $handle = is_string($shopifyRow['handle'] ?? null) && trim($shopifyRow['handle']) !== ''
        ? trim($shopifyRow['handle'])
        : $row['handle'];

    $title = is_string($shopifyRow['title'] ?? null) && trim($shopifyRow['title']) !== ''
        ? trim($shopifyRow['title'])
        : trim($row['title']);

    $html = $contentExport->bodyHtmlForProduct($product);
    $description = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');
    if ($description === '') {
        $gaps[] = ['sku' => $sku, 'issue' => 'empty_description'];
    }

    $imageLink = is_array($shopifyRow['featuredMedia']['preview']['image'] ?? null)
        && is_string($shopifyRow['featuredMedia']['preview']['image']['url'] ?? null)
        ? trim($shopifyRow['featuredMedia']['preview']['image']['url'])
        : null;
    if ($imageLink === null || $imageLink === '') {
        $gaps[] = ['sku' => $sku, 'issue' => 'missing_image_link'];
        $imageLink = '';
    }

    $variantNode = is_array($shopifyRow['variants']['nodes'][0] ?? null)
        ? $shopifyRow['variants']['nodes'][0]
        : null;
    $price = is_string($variantNode['price'] ?? null) || is_numeric($variantNode['price'] ?? null)
        ? (float) $variantNode['price']
        : (float) $row['price'];
    if ($variantNode === null) {
        $gaps[] = ['sku' => $sku, 'issue' => 'shopify_variant_missing_used_batch_price'];
    }

    $barcode = is_string($variantNode['barcode'] ?? null) && trim($variantNode['barcode']) !== ''
        ? trim($variantNode['barcode'])
        : $row['gtin'];
    if (! $eligibility->isValidGtin($barcode)) {
        $gaps[] = ['sku' => $sku, 'issue' => 'invalid_gtin'];
    }

    $tags = parseShopifyTags($shopifyRow['tags'] ?? null);
    if ($eligibility->isDepositPreorderListing($product, $price, $tags)) {
        $gaps[] = ['sku' => $sku, 'issue' => 'deposit_preorder_price_risk'];
    }

    $qty = is_numeric($variantNode['inventoryQuantity'] ?? null)
        ? (int) $variantNode['inventoryQuantity']
        : 0;
    $availability = $qty > 0 ? 'in_stock' : 'out_of_stock';
    if ($row['in_stock'] === 'yes' && $availability === 'out_of_stock') {
        $gaps[] = ['sku' => $sku, 'issue' => 'batch_in_stock_but_shopify_zero'];
    }

    $brand = is_string($shopifyRow['vendor'] ?? null) && trim($shopifyRow['vendor']) !== ''
        ? trim($shopifyRow['vendor'])
        : $row['proposed_shopify_vendor'];

    $items[] = [
        'id' => $sku,
        'title' => $title,
        'description' => mb_substr($description, 0, 5000),
        'link' => "{$baseUrl}/products/{$handle}",
        'image_link' => $imageLink,
        'availability' => $availability,
        'price' => number_format($price, 2, '.', '').' CAD',
        'condition' => 'new',
        'brand' => $brand,
        'gtin' => preg_replace('/\D+/', '', $barcode) ?? '',
    ];
}

$xml = buildGoogleRssXml($items, $baseUrl);
File::put($outXml, $xml);

echo json_encode([
    'batch_rows' => count($batch),
    'feed_items' => count($items),
    'gap_count' => count($gaps),
    'gaps' => $gaps,
    'output' => $outXml,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

/**
 * @param  list<array<string, string>>  $items
 */
function buildGoogleRssXml(array $items, string $shopUrl): string
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->formatOutput = true;

    $rss = $doc->createElement('rss');
    $rss->setAttribute('version', '2.0');
    $rss->setAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
    $doc->appendChild($rss);

    $channel = $doc->createElement('channel');
    $rss->appendChild($channel);

    appendTextElement($doc, $channel, 'title', 'Operation V Studio — Merchant Center initial batch (dry-run)');
    appendTextElement($doc, $channel, 'link', $shopUrl);
    appendTextElement($doc, $channel, 'description', 'Approved 100-SKU launch set; not registered in Merchant Center.');

    foreach ($items as $item) {
        $itemEl = $doc->createElement('item');
        $channel->appendChild($itemEl);

        foreach ($item as $key => $value) {
            $gName = 'g:'.$key;
            appendTextElement($doc, $itemEl, $gName, $value, 'http://base.google.com/ns/1.0');
        }
    }

    return $doc->saveXML() ?: '';
}

function appendTextElement(DOMDocument $doc, DOMElement $parent, string $name, string $value, ?string $ns = null): void
{
    $el = $ns !== null
        ? $doc->createElementNS($ns, $name)
        : $doc->createElement($name);
    $el->appendChild($doc->createTextNode($value));
    $parent->appendChild($el);
}

/** @return list<string> */
function parseShopifyTags(mixed $tags): array
{
    if (is_string($tags)) {
        return array_values(array_filter(array_map('trim', explode(',', $tags))));
    }

    return is_array($tags) ? array_map('strval', $tags) : [];
}
