<?php

declare(strict_types=1);

use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Models\Product;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);
$proposals = $data['proposals'] ?? [];

function normalizeWords(string $title): array
{
    $t = trim(preg_replace('/\s*\(PO\)\s*$/i', '', $title) ?? $title);
    $t = mb_strtolower($t);
    $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t) ?? $t;
    $parts = preg_split('/\s+/', trim($t)) ?: [];

    return array_values(array_filter($parts, fn ($p) => $p !== ''));
}

function isCapsOnlyChange(string $current, string $proposed): bool
{
    return normalizeWords($current) === normalizeWords($proposed);
}

function loadScoped(array $proposals): array
{
    $scoped = [];
    foreach ($proposals as $p) {
        if (($p['confidence'] ?? '') !== 'HIGH') {
            continue;
        }
        if (($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY') {
            continue;
        }
        if (($p['change_type'] ?? '') !== 'product_title') {
            continue;
        }
        $current = (string) ($p['current_title'] ?? '');
        $proposed = (string) ($p['proposed_product_title'] ?? '');
        if ($current === $proposed || ! isCapsOnlyChange($current, $proposed)) {
            continue;
        }
        $sku = (string) $p['sku'];
        if (! isset($scoped[$sku])) {
            $scoped[$sku] = $p;
        }
    }

    return $scoped;
}

$mode = $argv[1] ?? 'dry-run';
$scoped = loadScoped($proposals);

/** @var list<string> $canarySkus */
$canarySkus = [
    '5055610', // HG Strike Freedom
    '5063030', // HG Aerial
    '5065313', // HG Demi Barding
    '5061603', // RG
    '5069173', // RG
    '5068707', // MG Barbatos Lupus
    '5057065', // MG
    '5067431', // HG long?
    '5072542', // mixed
    '5064252', // mixed
];

foreach ($canarySkus as $sku) {
    if (! isset($scoped[$sku])) {
        fwrite(STDERR, "Canary SKU not in scope: {$sku}\n");
        exit(1);
    }
}

$titleOnlyPush = new ShopifyProductPushOptionsDTO(
    info: true,
    images: false,
    quantities: false,
    price: false,
    publishStatus: false,
    salesChannels: false,
);

function skusForMode(string $mode, array $scoped, array $canarySkus): array
{
    if ($mode === 'canary') {
        return $canarySkus;
    }
    if ($mode === 'remainder') {
        return array_values(array_diff(array_keys($scoped), $canarySkus));
    }
    if ($mode === 'dry-run') {
        return array_keys($scoped);
    }

    fwrite(STDERR, "Usage: php opv-phase5c-apply.php dry-run|canary|remainder\n");
    exit(1);
}

$skus = skusForMode($mode, $scoped, $canarySkus);
$results = ['mode' => $mode, 'count' => count($skus), 'updated' => [], 'errors' => []];

if ($mode === 'dry-run') {
    foreach ($skus as $sku) {
        $p = $scoped[$sku];
        $results['updated'][] = [
            'sku' => $sku,
            'current' => $p['current_title'],
            'proposed' => $p['proposed_product_title'],
            'shopify_product_id' => $p['shopify_product_id'] ?? null,
            'handle' => $p['handle'] ?? null,
        ];
    }
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit(0);
}

foreach ($skus as $sku) {
    $p = $scoped[$sku];
    $proposed = (string) $p['proposed_product_title'];
    $product = Product::query()->where('sku', $sku)->first();
    if ($product === null) {
        $results['errors'][] = ['sku' => $sku, 'error' => 'ERP not found'];

        continue;
    }
    $before = (string) $product->description;
    if ($before !== (string) $p['current_title']) {
        $results['errors'][] = [
            'sku' => $sku,
            'error' => 'current_title_mismatch',
            'erp' => $before,
            'plan' => $p['current_title'],
        ];

        continue;
    }
    $product->description = $proposed;
    $product->save();
    $results['updated'][] = ['sku' => $sku, 'description' => $proposed];
}

/** @var ShopifyProductPushBySkusService $push */
$push = $app->make(ShopifyProductPushBySkusService::class);
$pushSkus = array_map(
    fn ($row) => (string) ($row['sku'] ?? ''),
    $results['updated'],
);
$pushSkus = array_values(array_filter($pushSkus, fn ($s) => $s !== ''));
if ($pushSkus !== []) {
    $results['shopify_push'] = $push->push($pushSkus, $titleOnlyPush);
}

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
