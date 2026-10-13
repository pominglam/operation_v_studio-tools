<?php

declare(strict_types=1);

use App\Models\StorePreorder;
use App\Support\StorePreorders\StorePreorderStatus;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$batchPath = __DIR__.'/../docs/planning/merchant-center-initial-batch.csv';
$previewPath = __DIR__.'/../docs/planning/merchant-center-launch-set-preview.csv';

$openSkus = StorePreorder::query()
    ->where('status', '=', StorePreorderStatus::OPEN)
    ->join('products', 'products.id', '=', 'store_preorders.product_id')
    ->pluck('products.sku')
    ->map(static fn ($s) => (string) $s)
    ->all();

$batchSkus = [];
$fh = fopen($batchPath, 'rb');
fgetcsv($fh);
while (($row = fgetcsv($fh)) !== false) {
    $batchSkus[] = (string) $row[0];
}
fclose($fh);

$overlap = array_values(array_intersect($openSkus, $batchSkus));

$depositInPreview = 0;
$fh = fopen($previewPath, 'rb');
$headers = fgetcsv($fh);
while (($data = fgetcsv($fh)) !== false) {
    $row = array_combine($headers, $data);
    if (($row['Deposit Preorder'] ?? '') === 'yes') {
        $depositInPreview++;
    }
}
fclose($fh);

echo 'Open store preorders (ERP): '.count($openSkus).PHP_EOL;
echo 'Deposit preorder=yes in preview CSV: '.$depositInPreview.PHP_EOL;
echo 'Initial batch size: '.count($batchSkus).PHP_EOL;
echo 'Open preorder SKUs in batch (must be 0): '.count($overlap).PHP_EOL;
if ($overlap !== []) {
    echo 'Overlap: '.implode(', ', $overlap).PHP_EOL;
    exit(1);
}

exit(0);
