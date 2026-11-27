<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Models\Product;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);

$query = <<<'GQL'
query ProductById($id: ID!) {
  product(id: $id) { title }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);
$needPush = [];

foreach ($data['proposals'] ?? [] as $p) {
    if (($p['confidence'] ?? '') !== 'HIGH' || ($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY' || ($p['change_type'] ?? '') !== 'product_title') {
        continue;
    }
    $sku = (string) $p['sku'];
    if (isset($needPush[$sku])) {
        continue;
    }
    $expected = (string) ($p['proposed_product_title'] ?? '');
    $prod = Product::query()->where('sku', $sku)->first();
    if ($prod === null || (string) $prod->description !== $expected) {
        continue;
    }
    $gid = (string) ($p['shopify_product_gid'] ?? '');
    if ($gid === '') {
        $needPush[$sku] = 'missing_gid';

        continue;
    }
    $resp = $client->query($query, ['id' => $gid]);
    $title = (string) ($resp['data']['product']['title'] ?? '');
    if ($title !== $expected) {
        $needPush[$sku] = $title;
    }
}

$skus = array_keys($needPush);
echo 'Need push: '.count($skus).PHP_EOL;

if ($skus === []) {
    exit(0);
}

$titleOnlyPush = new ShopifyProductPushOptionsDTO(
    info: true,
    images: false,
    quantities: false,
    price: false,
    publishStatus: false,
    salesChannels: false,
);

/** @var ShopifyProductPushBySkusService $push */
$push = $app->make(ShopifyProductPushBySkusService::class);
$result = $push->push(array_map('strval', $skus), $titleOnlyPush);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
