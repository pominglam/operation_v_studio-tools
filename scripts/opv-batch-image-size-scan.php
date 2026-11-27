<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedShopifySnapshotService;

$csv = base_path('docs/planning/merchant-center-initial-batch.csv');
$rows = array_map('str_getcsv', file($csv));
array_shift($rows);
$service = app(MerchantCenterDirectFeedShopifySnapshotService::class);

$heavy = [];
foreach ($rows as $row) {
    $sku = $row[0] ?? '';
    if ($sku === '') {
        continue;
    }
    $snap = $service->snapshotForSku($sku);
    if ($snap === null || $snap['image_url'] === '') {
        continue;
    }
    $url = $snap['image_url'];
    $ctx = stream_context_create(['http' => ['method' => 'HEAD', 'timeout' => 15]]);
    $headers = @get_headers($url, true, $ctx);
    $cl = $headers['Content-Length'] ?? null;
    if (is_array($cl)) {
        $cl = end($cl);
    }
    $bytes = is_numeric($cl) ? (int) $cl : 0;
    if ($bytes >= 5_000_000) {
        $heavy[] = ['sku' => $sku, 'bytes' => $bytes, 'url' => $url];
    }
    usleep(100_000);
}

usort($heavy, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);
echo json_encode($heavy, JSON_PRETTY_PRINT).PHP_EOL;
