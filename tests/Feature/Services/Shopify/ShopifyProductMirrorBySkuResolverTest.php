<?php

declare(strict_types=1);

use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('resolves mirror by erp handle when variant sku differs from erp sku', function (): void {
    $erpSku = 'HANDLE-LINK-'.Str::upper(Str::random(6));
    $erpHandle = 'handle-link-'.Str::lower(Str::random(6));
    $suffixSku = $erpSku.'-c7792ca0';
    $productGid = 'gid://shopify/Product/'.random_int(9_000_000_000, 9_999_999_999);
    $variantGid = 'gid://shopify/ProductVariant/'.random_int(9_000_000_000, 9_999_999_999);
    $now = now();

    DB::table('products')->insert([
        'uuid' => (string) Str::uuid(),
        'sku' => $erpSku,
        'handle' => $erpHandle,
        'description' => 'Handle link test',
        'vendor' => 'SNAA',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('shopify_products')->insert([
        'gid' => $productGid,
        'handle' => $erpHandle,
        'title' => 'Handle link test',
        'status' => 'ACTIVE',
        'vendor' => 'SNAA',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('shopify_product_variants')->insert([
        'gid' => $variantGid,
        'product_gid' => $productGid,
        'sku' => $suffixSku,
        'inventory_item_gid' => 'gid://shopify/InventoryItem/1',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $mirror = app(ShopifyProductMirrorBySkuResolver::class)->resolve($erpSku);

    expect($mirror)->not->toBeNull()
        ->and($mirror['product_gid'])->toBe($productGid)
        ->and($mirror['variant_gid'])->toBe($variantGid)
        ->and($mirror['shopify_handle'])->toBe($erpHandle)
        ->and($mirror['shopify_status'])->toBe('ACTIVE');
});
