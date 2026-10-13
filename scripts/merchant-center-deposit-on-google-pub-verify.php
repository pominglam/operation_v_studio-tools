<?php

declare(strict_types=1);

use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Write\ShopifyGooglePublicationMembershipService;
use App\Support\StorePreorders\StorePreorderStatus;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pubGid = (string) config('merchant_center.google_publication_gid');
$membership = app(ShopifyGooglePublicationMembershipService::class)->fetchAllProductNodes($pubGid);

$openSkus = StorePreorder::query()
    ->where('status', '=', StorePreorderStatus::OPEN)
    ->join('products', 'products.id', '=', 'store_preorders.product_id')
    ->pluck('products.sku')
    ->map(static fn ($s) => (string) $s)
    ->all();

$onGoogle = [];
foreach ($membership as $node) {
    foreach ($node['skus'] as $sku) {
        $onGoogle[$sku] = true;
    }
}

$publishedPreorders = array_values(array_filter($openSkus, static fn (string $sku): bool => isset($onGoogle[$sku])));

echo 'Open preorders: '.count($openSkus).PHP_EOL;
echo 'On Google publication: '.count($publishedPreorders).PHP_EOL;
if ($publishedPreorders !== []) {
    echo implode(', ', $publishedPreorders).PHP_EOL;
    exit(1);
}

exit(0);
