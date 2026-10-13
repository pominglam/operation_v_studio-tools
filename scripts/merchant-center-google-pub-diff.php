<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\Shopify\Admin\Write\ShopifyGooglePublicationMembershipService;
use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;

$loader = app(MerchantCenterInitialBatchLoader::class);
$batch = $loader->loadValidated(base_path('docs/planning/merchant-center-initial-batch.csv'));
$membership = app(ShopifyGooglePublicationMembershipService::class)
    ->fetchAllProductNodes((string) config('merchant_center.google_publication_gid'));

$batchSkus = array_fill_keys(array_column($batch, 'sku'), true);
$extra = [];
$memberSkuMap = [];

foreach ($membership as $node) {
    $inBatch = false;
    foreach ($node['skus'] as $sku) {
        $memberSkuMap[$sku] = $node;
        if (isset($batchSkus[$sku])) {
            $inBatch = true;
        }
    }
    if (! $inBatch) {
        $extra[] = $node;
    }
}

$missing = [];
foreach (array_keys($batchSkus) as $sku) {
    if (! isset($memberSkuMap[$sku])) {
        $missing[] = $sku;
    }
}

echo json_encode([
    'batch_row_count' => count($batch),
    'publication_product_count' => count($membership),
    'extra_products' => $extra,
    'missing_batch_skus' => $missing,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
