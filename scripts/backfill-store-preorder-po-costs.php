<?php

declare(strict_types=1);

/**
 * Backfill store_preorders.po_cost_cad (and product.latest_unit_cost when empty)
 * for open offers missing PO cost.
 *
 * 1) Copy products.latest_unit_cost when present.
 * 2) Plamod listing-preview crawl for remaining digit SKUs.
 */

use App\Models\Product;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Listing\StorePreorderListingPreviewService;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$preview = $app->make(StorePreorderListingPreviewService::class);

$offers = StorePreorder::query()
    ->with('product')
    ->where('status', StorePreorderStatus::OPEN)
    ->where(function ($q): void {
        $q->whereNull('po_cost_cad')->orWhere('po_cost_cad', '<=', 0);
    })
    ->orderBy('plamod_sku')
    ->get();

$copied = 0;
$crawled = 0;
$failed = [];

foreach ($offers as $offer) {
    /** @var StorePreorder $offer */
    $sku = trim((string) $offer->plamod_sku);
    $product = $offer->product;

    $fromProduct = $product?->latest_unit_cost;
    if ($fromProduct !== null && (float) $fromProduct > 0) {
        $cost = number_format((float) $fromProduct, 2, '.', '');
        $offer->po_cost_cad = $cost;
        $offer->save();
        $copied++;
        echo "copied\t{$sku}\t{$cost}\n";

        continue;
    }

    if ($sku === '' || ! preg_match('/^\d+$/', $sku)) {
        $failed[] = [$sku, 'not_plamod_sku'];
        echo "skip\t{$sku}\tnot_plamod_sku\n";

        continue;
    }

    try {
        $result = $preview->preview('https://plamod.com/retailer/products/'.$sku);
        $po = $result->poCostCad;
        if ($po === null || (float) $po <= 0) {
            $failed[] = [$sku, 'no_po_on_pdp'];
            echo "fail\t{$sku}\tno_po_on_pdp\n";

            continue;
        }
        $cost = number_format((float) $po, 2, '.', '');
        DB::transaction(function () use ($offer, $product, $cost): void {
            $offer->po_cost_cad = $cost;
            $offer->save();
            if ($product instanceof Product) {
                if ($product->latest_unit_cost === null || (float) $product->latest_unit_cost <= 0) {
                    $product->latest_unit_cost = $cost;
                    $product->save();
                }
            }
        });
        $crawled++;
        echo "crawl\t{$sku}\t{$cost}\n";
    } catch (Throwable $e) {
        $failed[] = [$sku, $e->getMessage()];
        echo "fail\t{$sku}\t".$e->getMessage()."\n";
    }
}

echo "done copied={$copied} crawled={$crawled} failed=".count($failed)."\n";
