<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\StorePreorder;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Str;

it('excludes open store preorders from google launch eligibility', function (): void {
    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'E2E-MC-PREORDER-'.Str::random(8),
        'description' => 'E2E MC preorder guard',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'manufacturer' => 'BANDAI HOBBY',
        'published_on_shopify' => true,
        'available_qty' => 5,
        'barcode' => '4573102603586',
    ]);

    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $product->id,
        'plamod_sku' => (string) $product->sku,
        'status' => StorePreorderStatus::OPEN,
        'close_mode' => 'window',
        'deposit_percent' => '20.00',
        'cap_qty' => 10,
        'selling_price_cad' => '100.00',
        'po_cost_cad' => '50.00',
        'window_ends_on' => now()->addWeek()->toDateString(),
        'opened_at' => now(),
    ]);

    $eligibility = app(MerchantCenterLaunchEligibility::class);

    expect($eligibility->isOpenStorePreorder((int) $product->id))->toBeTrue()
        ->and($eligibility->isDepositPreorderListing($product, 20.00, ['sp:store-preorder']))->toBeTrue();

    StorePreorder::query()->where('product_id', '=', $product->id)->delete();
    Product::query()->whereKey($product->id)->delete();
});

it('never proposes erp supplier vendor as public shopify vendor', function (): void {
    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'E2E-MC-VENDOR-'.Str::random(8),
        'description' => 'E2E MC vendor guard',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'manufacturer' => 'BANDAI HOBBY',
        'vendor' => 'PLAMOD-SUPPLIER-SECRET',
        'brand' => 'LEGACY-BRAND',
        'published_on_shopify' => true,
        'available_qty' => 1,
    ]);

    $eligibility = app(MerchantCenterLaunchEligibility::class);
    $proposed = $eligibility->proposedShopifyVendor($product);

    expect($proposed)->toBe('Bandai Spirits')
        ->and($proposed)->not->toBe('PLAMOD-SUPPLIER-SECRET')
        ->and($proposed)->not->toBe('LEGACY-BRAND');

    Product::query()->whereKey($product->id)->delete();
});
