<?php

declare(strict_types=1);

/**
 * Read-only inventory search for HGUC MSZ-006 Zeta Gundam (2017 / Revive).
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$needles = [
    'zeta gundam',
    'zeta',
    'msz-006',
    'msz006',
    'msz 006',
    'hguc zeta',
    'hg zeta',
    // common Bandai product codes for HGUC Zeta Revive 2017
    '5055589',
    '4573102555890',
    'ban229111',
    '229111',
    'hguc 203',
    '#203',
    'revive',
];

$norm = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    $s = str_replace(['’', "'"], '', $s);
    $s = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $s);

    return trim((string) preg_replace('/\s+/u', ' ', $s));
};

$looksLikeHgucZetaMs = static function (string $title) use ($norm): bool {
    $n = $norm($title);
    $hasZeta = str_contains($n, 'zeta') || str_contains($n, 'msz 006') || str_contains($n, 'msz006');
    if (! $hasZeta) {
        return false;
    }
    // Exclude non-MS noise
    if (preg_match('/\bdecal\b|\bbuild\b|\blightning\b|\bzz\b|\bver\.?\s*ka\b|\brg\b|\bmg\b|\bbearing\b|\bbase\b/u', $n) === 1
        && ! str_contains($n, 'hg')) {
        // still allow if clearly HGUC
    }
    $isHg = preg_match('/\bhg(uc)?\b/u', $n) === 1 || str_contains($n, '1 144');
    $isRgMg = preg_match('/\b(rg|mg|pg|mgsd|mgex)\b/u', $n) === 1 && ! preg_match('/\bhg(uc)?\b/u', $n);
    if ($isRgMg) {
        return false;
    }
    if (str_contains($n, 'lightning') || str_contains($n, 'decal') || str_contains($n, 'zz gundam') || str_contains($n, 'full armor zz')) {
        return false;
    }

    // Prefer Zeta Gundam MS wording
    return $isHg && (str_contains($n, 'zeta gundam') || str_contains($n, 'msz 006') || (str_contains($n, 'zeta') && str_contains($n, 'gundam')));
};

echo '=== products (all columns scan) ==='.PHP_EOL;
$productCols = Schema::getColumnListing('products');
$select = array_values(array_intersect($productCols, [
    'id', 'sku', 'barcode', 'description', 'grade', 'series', 'available_qty', 'on_hand_qty',
    'hold_qty', 'archived_at', 'shopify_product_gid', 'shopify_variant_gid', 'vendor',
    'latest_unit_cost', 'created_at', 'updated_at',
]));
if ($select === []) {
    $select = ['sku', 'description'];
}

$products = DB::table('products')->select($select)->get();
$productHits = [];
foreach ($products as $p) {
    $blob = mb_strtolower(implode(' | ', array_map(static fn ($v) => (string) $v, (array) $p)));
    $matched = [];
    foreach ($needles as $needle) {
        if ($needle !== '' && str_contains($blob, mb_strtolower($needle))) {
            $matched[] = $needle;
        }
    }
    $title = (string) ($p->description ?? '');
    if ($matched !== [] || $looksLikeHgucZetaMs($title)) {
        $productHits[] = [
            'row' => $p,
            'matched' => $matched,
            'hguc_zeta_ms' => $looksLikeHgucZetaMs($title),
        ];
    }
}

echo 'broad_hits='.count($productHits).PHP_EOL;
foreach ($productHits as $hit) {
    $p = $hit['row'];
    echo sprintf(
        '  sku=%s barcode=%s grade=%s series=%s avail=%s archived=%s | %s | needles=[%s] hguc_zeta_ms=%s'.PHP_EOL,
        $p->sku ?? '',
        $p->barcode ?? '',
        $p->grade ?? '',
        $p->series ?? '',
        $p->available_qty ?? '',
        $p->archived_at ?? 'null',
        $p->description ?? '',
        implode(',', $hit['matched']),
        $hit['hguc_zeta_ms'] ? 'YES' : 'no'
    );
}

echo PHP_EOL.'=== purchase_order_items / products via PO lines ==='.PHP_EOL;
if (Schema::hasTable('purchase_order_items')) {
    $poiCols = Schema::getColumnListing('purchase_order_items');
    $q = DB::table('purchase_order_items as poi')
        ->leftJoin('products as p', 'p.id', '=', 'poi.product_id')
        ->leftJoin('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id');
    $q->where(function ($w): void {
        $w->where('p.description', 'like', '%Zeta%')
            ->orWhere('p.description', 'like', '%ZETA%')
            ->orWhere('p.description', 'like', '%MSZ-006%')
            ->orWhere('p.sku', 'like', '%5055589%')
            ->orWhere('p.barcode', 'like', '%4573102555890%')
            ->orWhere('p.barcode', 'like', '%5055589%');
        if (Schema::hasColumn('purchase_order_items', 'description')) {
            $w->orWhere('poi.description', 'like', '%Zeta%');
        }
        if (Schema::hasColumn('purchase_order_items', 'sku')) {
            $w->orWhere('poi.sku', 'like', '%Zeta%');
        }
    });
    $selectPoi = ['poi.id as poi_id', 'p.sku as product_sku', 'p.description as product_title', 'p.grade'];
    foreach (['quantity', 'qty_ordered', 'qty_received', 'unit_cost', 'vendor_sku'] as $c) {
        if (in_array($c, $poiCols, true)) {
            $selectPoi[] = 'poi.'.$c;
        }
    }
    if (Schema::hasColumn('purchase_orders', 'supplier_order_id')) {
        $selectPoi[] = 'po.supplier_order_id';
    }
    if (Schema::hasColumn('purchase_orders', 'ordered_date')) {
        $selectPoi[] = 'po.ordered_date';
    }
    if (Schema::hasColumn('purchase_orders', 'status')) {
        $selectPoi[] = 'po.status';
    }
    $poi = $q->select($selectPoi)->limit(80)->get();
    echo 'poi_hits='.$poi->count().PHP_EOL;
    foreach ($poi as $r) {
        echo '  '.json_encode($r, JSON_UNESCAPED_UNICODE).PHP_EOL;
    }
}

echo PHP_EOL.'=== shopify_products ==='.PHP_EOL;
if (Schema::hasTable('shopify_products')) {
    $shop = DB::table('shopify_products')
        ->where(function ($w): void {
            $w->where('title', 'like', '%Zeta%')
                ->orWhere('title', 'like', '%ZETA%')
                ->orWhere('title', 'like', '%MSZ-006%')
                ->orWhere('handle', 'like', '%zeta%')
                ->orWhere('handle', 'like', '%msz%');
        })
        ->get(['handle', 'title', 'status', 'legacy_numeric_id', 'gid']);
    echo 'shopify_hits='.$shop->count().PHP_EOL;
    foreach ($shop as $r) {
        echo "  {$r->status} | {$r->handle} | {$r->title}".PHP_EOL;
    }
}

echo PHP_EOL.'=== shopify_product_variants barcodes (if any) ==='.PHP_EOL;
foreach (['shopify_product_variants', 'shopify_variants'] as $table) {
    if (! Schema::hasTable($table)) {
        continue;
    }
    $cols = Schema::getColumnListing($table);
    echo "table={$table} cols=".implode(',', array_slice($cols, 0, 25)).PHP_EOL;
    $barcodeCol = null;
    foreach (['barcode', 'barcode_value', 'sku'] as $c) {
        if (in_array($c, $cols, true)) {
            $barcodeCol = $c;
            break;
        }
    }
    if ($barcodeCol === null) {
        continue;
    }
    $v = DB::table($table)
        ->where(function ($w) use ($barcodeCol): void {
            $w->where($barcodeCol, 'like', '%4573102555890%')
                ->orWhere($barcodeCol, 'like', '%5055589%')
                ->orWhere($barcodeCol, 'like', '%229111%');
        })
        ->limit(20)
        ->get();
    echo 'variant_code_hits='.$v->count().PHP_EOL;
    foreach ($v as $r) {
        echo '  '.json_encode($r, JSON_UNESCAPED_UNICODE).PHP_EOL;
    }
}

echo PHP_EOL.'=== plamod_instock_items ==='.PHP_EOL;
if (Schema::hasTable('plamod_instock_items')) {
    $pl = DB::table('plamod_instock_items')
        ->where(function ($w): void {
            $w->where('product_name', 'like', '%Zeta%')
                ->orWhere('product_name', 'like', '%ZETA%')
                ->orWhere('product_name', 'like', '%MSZ-006%')
                ->orWhere('sku', 'like', '%5055589%')
                ->orWhere('barcode', 'like', '%4573102555890%')
                ->orWhere('barcode', 'like', '%5055589%');
        })
        ->get(['sku', 'barcode', 'product_name', 'price_stock', 'pdp_orderable', 'pdp_available_qty']);
    echo 'plamod_hits='.$pl->count().PHP_EOL;
    foreach ($pl as $r) {
        echo "  {$r->sku} | bc={$r->barcode} | ord={$r->pdp_orderable} qty={$r->pdp_available_qty} | \${$r->price_stock} | {$r->product_name}".PHP_EOL;
    }
}

echo PHP_EOL.'=== plamod_preorders (if table) ==='.PHP_EOL;
if (Schema::hasTable('plamod_preorders')) {
    $cols = Schema::getColumnListing('plamod_preorders');
    $nameCol = in_array('product_name', $cols, true) ? 'product_name' : (in_array('title', $cols, true) ? 'title' : null);
    if ($nameCol !== null) {
        $pre = DB::table('plamod_preorders')
            ->where(function ($w) use ($nameCol): void {
                $w->where($nameCol, 'like', '%Zeta%')
                    ->orWhere($nameCol, 'like', '%MSZ-006%');
            })
            ->limit(30)
            ->get();
        echo 'preorder_hits='.$pre->count().PHP_EOL;
        foreach ($pre as $r) {
            echo '  '.json_encode($r, JSON_UNESCAPED_UNICODE).PHP_EOL;
        }
    }
}

echo PHP_EOL.'=== inventory site qty for any zeta product ids ==='.PHP_EOL;
if (Schema::hasTable('inventory_site_quantities') || Schema::hasTable('product_site_inventories') || Schema::hasTable('inventory_sites')) {
    // best-effort: find tables with product_id + qty
}

echo PHP_EOL.'DONE (read-only)'.PHP_EOL;
