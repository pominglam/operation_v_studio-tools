<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo '=== ERP: title/series zeta-ish ==='.PHP_EOL;
$rows = DB::table('products')
    ->where(function ($q): void {
        $q->where('description', 'like', '%Zeta%')
            ->orWhere('description', 'like', '%ZETA%')
            ->orWhere('description', 'like', '%MSZ-006%')
            ->orWhere('description', 'like', '%MSZ006%')
            ->orWhere('series', 'like', '%Zeta%');
    })
    ->select('sku', 'description', 'grade', 'series', 'available_qty')
    ->orderBy('grade')
    ->orderBy('description')
    ->get();

foreach ($rows as $r) {
    echo $r->sku.' | g='.$r->grade.' | avail='.$r->available_qty.' | s='.$r->series.' | '.$r->description.PHP_EOL;
}

echo PHP_EOL.'=== HG-grade rows whose TITLE looks like Zeta MS (not just series) ==='.PHP_EOL;
$hgHits = 0;
foreach ($rows as $r) {
    $g = mb_strtolower((string) $r->grade);
    $t = mb_strtolower((string) $r->description);
    $isHg = str_contains($g, 'hg') || preg_match('/\bhg(uc|bf)?\b/u', $t) === 1;
    if (! $isHg) {
        continue;
    }
    $titleIsZetaMs = preg_match('/\bzeta\b/u', $t) === 1
        || preg_match('/\bmsz[- ]?006\b/u', $t) === 1
        || preg_match('/\bz gundam\b/u', $t) === 1;
    if ($titleIsZetaMs) {
        $hgHits++;
        echo 'HIT '.$r->sku.' | '.$r->description.PHP_EOL;
    }
}
echo 'hg_title_zeta_hits='.$hgHits.PHP_EOL;

echo PHP_EOL.'=== Shopify mirror products (zeta) ==='.PHP_EOL;
if (Schema::hasTable('shopify_products')) {
    $cols = Schema::getColumnListing('shopify_products');
    echo 'columns: '.implode(',', array_slice($cols, 0, 30)).PHP_EOL;
    $titleCol = in_array('title', $cols, true) ? 'title' : (in_array('name', $cols, true) ? 'name' : null);
    if ($titleCol !== null) {
        $shop = DB::table('shopify_products')
            ->where($titleCol, 'like', '%Zeta%')
            ->orWhere($titleCol, 'like', '%ZETA%')
            ->orWhere($titleCol, 'like', '%MSZ-006%')
            ->limit(40)
            ->get();
        foreach ($shop as $r) {
            $arr = (array) $r;
            echo ($arr['handle'] ?? $arr['shopify_gid'] ?? $arr['id'] ?? '?').' | '.($arr[$titleCol] ?? '').PHP_EOL;
        }
        echo 'shopify_count='.$shop->count().PHP_EOL;
    }
}

echo PHP_EOL.'=== Plamod instock zeta ==='.PHP_EOL;
if (Schema::hasTable('plamod_instock_items')) {
    $cols = Schema::getColumnListing('plamod_instock_items');
    echo 'columns: '.implode(',', $cols).PHP_EOL;
    $titleCol = null;
    foreach (['title', 'name', 'product_name', 'description', 'item_name'] as $c) {
        if (in_array($c, $cols, true)) {
            $titleCol = $c;
            break;
        }
    }
    $skuCol = in_array('sku', $cols, true) ? 'sku' : (in_array('plamod_sku', $cols, true) ? 'plamod_sku' : null);
    if ($titleCol !== null) {
        $p = DB::table('plamod_instock_items')
            ->where(function ($q) use ($titleCol, $skuCol): void {
                $q->where($titleCol, 'like', '%Zeta%')
                    ->orWhere($titleCol, 'like', '%ZETA%')
                    ->orWhere($titleCol, 'like', '%MSZ-006%');
                if ($skuCol !== null) {
                    $q->orWhere($skuCol, 'like', '%Zeta%');
                }
            })
            ->limit(50)
            ->get();
        foreach ($p as $r) {
            $arr = (array) $r;
            echo ($skuCol ? ($arr[$skuCol] ?? '') : '').' | '.($arr[$titleCol] ?? '').PHP_EOL;
        }
        echo 'plamod_count='.$p->count().PHP_EOL;
    }
}
