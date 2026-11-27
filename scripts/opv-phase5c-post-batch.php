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

$query = <<<'GQL'
query ProductById($id: ID!) {
  product(id: $id) { title handle }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);

$scoped = [];
foreach ($data['proposals'] ?? [] as $p) {
    if (($p['confidence'] ?? '') !== 'HIGH' || ($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY' || ($p['change_type'] ?? '') !== 'product_title') {
        continue;
    }
    $sku = (string) $p['sku'];
    if (! isset($scoped[$sku])) {
        $scoped[$sku] = $p;
    }
}

$failures = [];
$titles = [];
$allCaps = [];
foreach ($scoped as $sku => $p) {
    $expected = (string) ($p['proposed_product_title'] ?? '');
    $expectedHandle = (string) ($p['current_handle'] ?? '');
    $prod = Product::query()->where('sku', $sku)->first();
    $erp = $prod !== null ? (string) $prod->description : '';
    if ($erp !== $expected) {
        $failures[] = ['sku' => $sku, 'layer' => 'erp', 'got' => $erp, 'expected' => $expected];
    }
    $gid = (string) ($p['shopify_product_gid'] ?? '');
    $resp = $client->query($query, ['id' => $gid]);
    $shop = $resp['data']['product'] ?? null;
    if (! is_array($shop)) {
        $failures[] = ['sku' => $sku, 'layer' => 'shopify_missing'];

        continue;
    }
    $title = (string) ($shop['title'] ?? '');
    $handle = (string) ($shop['handle'] ?? '');
    if ($title !== $expected) {
        $failures[] = ['sku' => $sku, 'layer' => 'shopify_title', 'got' => $title, 'expected' => $expected];
    }
    if ($handle !== $expectedHandle) {
        $failures[] = ['sku' => $sku, 'layer' => 'handle', 'got' => $handle, 'expected' => $expectedHandle];
    }
    $titles[$title][] = $sku;
    $subject = preg_replace('/^(HG|RG|MG)\s+1\/\d+\s+/i', '', $title) ?? $title;
    if ($subject === mb_strtoupper($subject) && preg_match('/[A-Z]{4,}/', $subject)) {
        $allCaps[] = ['sku' => $sku, 'title' => $title];
    }
}

$dupes = array_filter($titles, fn ($skus) => count($skus) > 1);

echo json_encode([
    'scoped' => count($scoped),
    'failures' => $failures,
    'failure_count' => count($failures),
    'duplicate_titles' => array_map(fn ($skus) => array_values($skus), $dupes),
    'all_caps_remaining' => $allCaps,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
