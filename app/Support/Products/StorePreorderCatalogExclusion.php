<?php

declare(strict_types=1);

namespace App\Support\Products;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Same default Products-grid store_preorder=exclude rules:
 * hide open offers, and closed store-preorder shells never received on a PO.
 */
final class StorePreorderCatalogExclusion
{
    /**
     * @param  EloquentBuilder<\App\Models\Product>  $query
     * @return EloquentBuilder<\App\Models\Product>
     */
    public static function applyToProductQuery(EloquentBuilder $query): EloquentBuilder
    {
        self::applyToBaseQuery($query->getQuery());

        return $query;
    }

    public static function applyToBaseQuery(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->whereNotExists(static function ($sub): void {
                $sub->select(DB::raw('1'))
                    ->from('store_preorders')
                    ->whereColumn('store_preorders.product_id', 'products.id')
                    ->where('store_preorders.status', '=', 'open');
            })
            ->where(static function ($outer): void {
                $outer->whereNotExists(static function ($sub): void {
                    $sub->select(DB::raw('1'))
                        ->from('store_preorders')
                        ->whereColumn('store_preorders.product_id', 'products.id');
                })->orWhereExists(static function ($sub): void {
                    $sub->select(DB::raw('1'))
                        ->from('purchase_order_items as poi')
                        ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
                        ->whereColumn('poi.product_id', 'products.id')
                        ->whereNotNull('po.received_date');
                });
            });
    }
}
