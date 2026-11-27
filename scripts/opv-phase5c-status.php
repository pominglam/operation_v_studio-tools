<?php

declare(strict_types=1);

use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);
$pending = [];
$done = [];
foreach ($data['proposals'] ?? [] as $p) {
    if (($p['confidence'] ?? '') !== 'HIGH' || ($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY' || ($p['change_type'] ?? '') !== 'product_title') {
        continue;
    }
    $sku = (string) $p['sku'];
    if (isset($done[$sku])) {
        continue;
    }
    $prod = Product::query()->where('sku', $sku)->first();
    $erp = $prod !== null ? (string) $prod->description : '';
    $target = (string) ($p['proposed_product_title'] ?? '');
    if ($erp === $target) {
        $done[$sku] = true;
    } else {
        $pending[] = $sku;
    }
}

echo json_encode(['done' => count($done), 'pending' => count($pending), 'pending_skus' => $pending], JSON_PRETTY_PRINT).PHP_EOL;
