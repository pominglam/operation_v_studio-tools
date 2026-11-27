<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);
$bySku = [];
foreach ($data['proposals'] ?? [] as $p) {
    $bySku[(string) $p['sku']] = $p;
}

$skus = array_slice($argv, 1);
$skipGmc = in_array('--skip-gmc', $skus, true);
if ($skipGmc) {
    $skus = array_values(array_filter($skus, fn ($s) => $s !== '--skip-gmc'));
}
if ($skus === []) {
    fwrite(STDERR, "Usage: php opv-phase5c-verify.php [--skip-gmc] SKU ...\n");
    exit(1);
}

$query = <<<'GQL'
query ProductById($id: ID!) {
  product(id: $id) {
    id
    title
    handle
    vendor
    variants(first: 1) {
      nodes {
        barcode
        price
        inventoryQuantity
        availableForSale
      }
    }
  }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);
$base = rtrim((string) config('services.shopify.storefront_base_url', 'https://operationvstudio.com'), '/');

$rows = [];
foreach ($skus as $sku) {
    $sku = strtoupper(trim($sku));
    $plan = $bySku[$sku] ?? null;
    $product = Product::query()->where('sku', $sku)->first();
    $erpTitle = $product !== null ? (string) $product->description : null;
    $expected = $plan !== null ? (string) ($plan['proposed_product_title'] ?? '') : '';
    $expectedHandle = $plan !== null ? (string) ($plan['current_handle'] ?? '') : '';

    $gid = $plan['shopify_product_gid'] ?? null;
    $shopify = null;
    if (is_string($gid) && $gid !== '') {
        $resp = $client->query($query, ['id' => $gid]);
        $shopify = $resp['data']['product'] ?? null;
    }

    $handle = is_array($shopify) ? (string) ($shopify['handle'] ?? '') : '';
    $url = $handle !== '' ? "{$base}/products/{$handle}" : null;
    $pdp = ['h1' => null, 'jsonld_name' => null, 'http' => null];
    if ($url !== null) {
        $ctx = stream_context_create(['http' => ['timeout' => 25, 'header' => "User-Agent: OPV-Phase5C-Verify\r\n"]]);
        $html = @file_get_contents($url, false, $ctx);
        $pdp['http'] = is_string($html) ? 200 : 0;
        if (is_string($html)) {
            if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
                $pdp['h1'] = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($m[1]))) ?? '');
            }
            if (preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/is', $html, $blocks)) {
                foreach ($blocks[1] as $json) {
                    $decoded = json_decode(trim($json), true);
                    if (! is_array($decoded)) {
                        continue;
                    }
                    $nodes = isset($decoded['@graph']) && is_array($decoded['@graph']) ? $decoded['@graph'] : [$decoded];
                    foreach ($nodes as $node) {
                        if (! is_array($node)) {
                            continue;
                        }
                        $type = $node['@type'] ?? '';
                        $isProduct = $type === 'Product' || (is_array($type) && in_array('Product', $type, true));
                        if ($isProduct && isset($node['name']) && is_string($node['name'])) {
                            $pdp['jsonld_name'] = $node['name'];
                            break 2;
                        }
                    }
                }
            }
        }
    }

    $variant = is_array($shopify) ? ($shopify['variants']['nodes'][0] ?? null) : null;
    $rows[] = [
        'sku' => $sku,
        'erp_title_ok' => $erpTitle === $expected,
        'erp_title' => $erpTitle,
        'expected_title' => $expected,
        'shopify_title_ok' => is_array($shopify) && (string) ($shopify['title'] ?? '') === $expected,
        'shopify_title' => is_array($shopify) ? ($shopify['title'] ?? null) : null,
        'handle_ok' => $handle === $expectedHandle,
        'handle' => $handle,
        'expected_handle' => $expectedHandle,
        'url' => $url,
        'h1_ok' => ($pdp['h1'] ?? '') === $expected,
        'h1' => $pdp['h1'],
        'jsonld_ok' => ($pdp['jsonld_name'] ?? '') === $expected,
        'jsonld_name' => $pdp['jsonld_name'],
        'vendor' => is_array($shopify) ? ($shopify['vendor'] ?? null) : null,
        'barcode' => is_array($variant) ? ($variant['barcode'] ?? null) : null,
        'price' => is_array($variant) ? ($variant['price'] ?? null) : null,
        'available_for_sale' => is_array($variant) ? ($variant['availableForSale'] ?? null) : null,
    ];
}

$membershipCount = null;
if (! $skipGmc) {
    /** @var \App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedService $feed */
    $feed = $app->make(\App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedService::class);
    $reportBefore = $feed->generateReport(false);
    $membershipCount = (int) ($reportBefore['approved_ids'] ?? 0);
}

echo json_encode([
    'verified_at' => gmdate('c'),
    'gmc_dry_run_membership' => $membershipCount,
    'rows' => $rows,
    'all_pass' => array_reduce($rows, fn ($ok, $r) => $ok
        && ($r['erp_title_ok'] ?? false)
        && ($r['shopify_title_ok'] ?? false)
        && ($r['handle_ok'] ?? false)
        && ($r['h1_ok'] ?? false)
        && ($r['jsonld_ok'] ?? false), true),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
