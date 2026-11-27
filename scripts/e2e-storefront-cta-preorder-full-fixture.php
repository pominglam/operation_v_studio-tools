<?php

declare(strict_types=1);

/**
 * Temporarily force one open store-preorder SKU to Preorder full (Shopify qty 0 + ERP sellable 0)
 * for listing CTA e2e, then restore. Usage:
 *   php scripts/e2e-storefront-cta-preorder-full-fixture.php arm
 *   php scripts/e2e-storefront-cta-preorder-full-fixture.php restore
 */

use App\Models\Product;
use App\Services\Shopify\Admin\Write\ShopifyInventoryLocationResolver;
use App\Services\Shopify\Admin\Write\ShopifyInventorySetQuantitiesWriter;
use App\Services\Storefront\ModelKitStorefrontIndexRebuildService;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$sku = '5085099';
$statePath = storage_path('app/e2e-cta-preorder-full-fixture.json');
$mode = $argv[1] ?? '';

if (! in_array($mode, ['arm', 'restore'], true)) {
    fwrite(STDERR, "Usage: php scripts/e2e-storefront-cta-preorder-full-fixture.php arm|restore\n");
    exit(1);
}

$product = Product::query()->where('sku', $sku)->first();
if (! $product) {
    fwrite(STDERR, "SKU {$sku} not found\n");
    exit(1);
}

$variant = DB::table('shopify_product_variants as v')
    ->join('shopify_products as sp', 'sp.gid', '=', 'v.product_gid')
    ->where('v.sku', $sku)
    ->first(['v.inventory_item_gid', 'v.inventory_quantity', 'sp.handle', 'sp.gid']);

if (! $variant || ! is_string($variant->inventory_item_gid) || $variant->inventory_item_gid === '') {
    fwrite(STDERR, "Missing Shopify inventory item for {$sku}\n");
    exit(1);
}

$locationGid = app(ShopifyInventoryLocationResolver::class)->resolveLocationGid();
$writer = app(ShopifyInventorySetQuantitiesWriter::class);

if ($mode === 'arm') {
    $shopifyQty = (int) ($variant->inventory_quantity ?? 0);
    $erpQty = (int) ($product->available_qty ?? 0);

    if (is_file($statePath)) {
        /** @var array{handle?:string,erp_available_qty?:int,shopify_qty?:int,inventory_item_gid?:string} $existing */
        $existing = json_decode((string) file_get_contents($statePath), true, 512, JSON_THROW_ON_ERROR);
        // Re-assert qty 0 when a prior arm left state but inventory drifted back.
        if ($erpQty > 0 || $shopifyQty > 0) {
            $product->available_qty = 0;
            $product->save();
            $result = $writer->setAvailableAtLocation($locationGid, [[
                'inventory_item_gid' => $variant->inventory_item_gid,
                'quantity' => 0,
            ]]);
            if (($result['failed'] ?? 0) > 0) {
                fwrite(STDERR, 'inventory set failed: '.json_encode($result['errors'])."\n");
                exit(1);
            }
            DB::table('shopify_product_variants')
                ->where('sku', $sku)
                ->update(['inventory_quantity' => 0]);
            app(ModelKitStorefrontIndexRebuildService::class)->rebuild();
        }
        echo json_encode([
            'ok' => true,
            'mode' => 'arm',
            'already' => true,
            'reasserted' => $erpQty > 0 || $shopifyQty > 0,
            'handle' => $existing['handle'] ?? $variant->handle,
        ], JSON_UNESCAPED_UNICODE)."\n";
        exit(0);
    }

    if ($shopifyQty <= 0 && $erpQty <= 0) {
        fwrite(STDERR, "Refusing to arm: {$sku} already at qty 0 with no restore state\n");
        exit(1);
    }

    $state = [
        'sku' => $sku,
        'handle' => $variant->handle,
        'erp_available_qty' => max(1, $erpQty),
        'shopify_qty' => max(1, $shopifyQty > 0 ? $shopifyQty : $erpQty),
        'inventory_item_gid' => $variant->inventory_item_gid,
        'armed_at' => now()->toIso8601String(),
    ];
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT)."\n");

    $product->available_qty = 0;
    $product->save();

    $result = $writer->setAvailableAtLocation($locationGid, [[
        'inventory_item_gid' => $variant->inventory_item_gid,
        'quantity' => 0,
    ]]);
    if (($result['failed'] ?? 0) > 0) {
        fwrite(STDERR, 'inventory set failed: '.json_encode($result['errors'])."\n");
        exit(1);
    }

    DB::table('shopify_product_variants')
        ->where('sku', $sku)
        ->update(['inventory_quantity' => 0]);

    app(ModelKitStorefrontIndexRebuildService::class)->rebuild();
    echo json_encode(['ok' => true, 'mode' => 'arm', 'handle' => $variant->handle], JSON_UNESCAPED_UNICODE)."\n";
    exit(0);
}

if (! is_file($statePath)) {
    fwrite(STDERR, "No fixture state at {$statePath}; nothing to restore\n");
    exit(0);
}

/** @var array{sku:string,handle:string,erp_available_qty:int,shopify_qty:int,inventory_item_gid:string} $state */
$state = json_decode((string) file_get_contents($statePath), true, 512, JSON_THROW_ON_ERROR);

$product->available_qty = (int) $state['erp_available_qty'];
$product->save();

$result = $writer->setAvailableAtLocation($locationGid, [[
    'inventory_item_gid' => (string) $state['inventory_item_gid'],
    'quantity' => (int) $state['shopify_qty'],
]]);
if (($result['failed'] ?? 0) > 0) {
    fwrite(STDERR, 'inventory restore failed: '.json_encode($result['errors'])."\n");
    exit(1);
}

DB::table('shopify_product_variants')
    ->where('sku', $sku)
    ->update(['inventory_quantity' => (int) $state['shopify_qty']]);

app(ModelKitStorefrontIndexRebuildService::class)->rebuild();
@unlink($statePath);
echo json_encode(['ok' => true, 'mode' => 'restore', 'handle' => $state['handle']], JSON_UNESCAPED_UNICODE)."\n";
