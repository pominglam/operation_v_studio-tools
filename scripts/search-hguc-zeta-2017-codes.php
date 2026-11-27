<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$codes = [
    '0215633',
    '4549660156338',
    '2374531',
    '0220701', // clear color
    '4549660207016',
    'HGUC 203',
    '#203',
];

echo '=== exact code hits in products ==='.PHP_EOL;
foreach ($codes as $c) {
    $n = DB::table('products')
        ->where('sku', 'like', '%'.$c.'%')
        ->orWhere('barcode', 'like', '%'.$c.'%')
        ->orWhere('description', 'like', '%'.$c.'%')
        ->count();
    echo "  {$c} => {$n}".PHP_EOL;
}

echo PHP_EOL.'=== shopify variant barcode/sku ==='.PHP_EOL;
if (Schema::hasTable('shopify_product_variants')) {
    foreach (['4549660156338', '0215633', '2374531'] as $c) {
        $n = DB::table('shopify_product_variants')
            ->where('barcode', 'like', '%'.$c.'%')
            ->orWhere('sku', 'like', '%'.$c.'%')
            ->count();
        echo "  variant {$c} => {$n}".PHP_EOL;
    }
}

echo PHP_EOL.'=== plamod tables ==='.PHP_EOL;
foreach (['plamod_instock_items', 'plamod_preorders'] as $table) {
    if (! Schema::hasTable($table)) {
        continue;
    }
    foreach (['4549660156338', '0215633', 'Zeta Gundam', 'HGUC ZETA'] as $c) {
        $q = DB::table($table)->where(function ($w) use ($c, $table): void {
            $w->where('sku', 'like', '%'.$c.'%');
            if (Schema::hasColumn($table, 'barcode')) {
                $w->orWhere('barcode', 'like', '%'.$c.'%');
            }
            if (Schema::hasColumn($table, 'product_name')) {
                $w->orWhere('product_name', 'like', '%'.$c.'%');
            }
        });
        echo "  {$table} ~ {$c} => ".$q->count().PHP_EOL;
    }
}

echo PHP_EOL.'=== products title contains HGUC + Zeta (strict) ==='.PHP_EOL;
$strict = DB::table('products')
    ->where(function ($w): void {
        $w->where('description', 'like', '%HGUC%Zeta%')
            ->orWhere('description', 'like', '%HGUC%ZETA%')
            ->orWhere('description', 'like', '%Zeta Gundam%')
            ->orWhere('description', 'like', '%ZETA GUNDAM%')
            ->orWhere('description', 'like', '%MSZ-006%');
    })
    ->get(['sku', 'barcode', 'description', 'grade', 'available_qty', 'archived_at']);
foreach ($strict as $r) {
    echo "  {$r->sku} | {$r->barcode} | g={$r->grade} avail={$r->available_qty} arch=".($r->archived_at ?? 'null')." | {$r->description}".PHP_EOL;
}

echo PHP_EOL.'=== PO lines ever for those product ids ==='.PHP_EOL;
$ids = $strict->pluck('sku')->all();
if ($ids !== [] && Schema::hasTable('purchase_order_items')) {
    $poi = DB::table('purchase_order_items as poi')
        ->join('products as p', 'p.id', '=', 'poi.product_id')
        ->whereIn('p.sku', $ids)
        ->leftJoin('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
        ->select('p.sku', 'p.description', 'poi.qty_ordered', 'poi.qty_received', 'po.ordered_date', 'po.supplier_order_id')
        ->get();
    foreach ($poi as $r) {
        echo "  {$r->sku} ord={$r->qty_ordered} recv={$r->qty_received} date={$r->ordered_date} supplier={$r->supplier_order_id} | {$r->description}".PHP_EOL;
    }
}
