<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Shopify\ShopifyProduct;
use App\Models\Shopify\ShopifyProductVariant;
use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Write\ShopifyProductPushTagsResolver;
use App\Support\Products\Storefront\StorefrontTag;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class)->use(RefreshDatabase::class);

it('merges mk taxonomy tags with open store-preorder tag on info push', function (): void {
    $productGid = 'gid://shopify/Product/88006';
    ShopifyProduct::query()->create([
        'gid' => $productGid,
        'handle' => 'mgsd-kshatriya',
        'title' => 'MGSD KSHATRIYA',
        'status' => 'ACTIVE',
        'payload_json' => ['tags' => ['sp:store-preorder']],
    ]);
    ShopifyProductVariant::query()->create([
        'gid' => 'gid://shopify/ProductVariant/88007',
        'product_gid' => $productGid,
        'sku' => '5074303',
    ]);

    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => '5074303',
        'description' => 'MGSD KSHATRIYA',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'grade' => 'MGSD',
        'subline' => 'MGSD',
        'series' => 'Gundam Unicorn',
        'product_line' => 'Gunpla',
        'franchise' => 'Gundam',
    ]);

    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $product->id,
        'plamod_sku' => '5074303',
        'status' => StorePreorderStatus::OPEN,
        'deposit_percent' => 20,
        'opened_at' => now(),
    ]);

    $resolver = app(ShopifyProductPushTagsResolver::class);
    $tags = $resolver->tagsForProductSet($product, $productGid, true, true);

    expect($tags)->toContain(StorefrontTag::STORE_PREORDER, StorefrontTag::MK_DEPT_MODEL_KITS, StorefrontTag::mkGrade('mgsd'));
});

it('keeps the store-preorder tag for closed never-received shells on catalog push', function (): void {
    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => '5084718',
        'description' => 'RG 1/144 GUNDAM GROUND TYPE',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'grade' => 'RG',
        'latest_arrival' => false,
    ]);

    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $product->id,
        'plamod_sku' => '5084718',
        'status' => StorePreorderStatus::CLOSED,
        'deposit_percent' => 20,
        'opened_at' => now()->subDays(10),
        'closed_at' => now()->subDay(),
    ]);

    $resolver = app(ShopifyProductPushTagsResolver::class);
    $tags = $resolver->tagsForProductSet($product, null, true, true);

    expect($tags)->toContain(StorefrontTag::STORE_PREORDER)
        ->and($tags)->toContain(StorefrontTag::MK_DEPT_MODEL_KITS);
});

it('strips the store-preorder tag when a closed offer was received on a PO', function (): void {
    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'snaa-sc-006-thunder-incise-grace',
        'description' => 'SNAA Thunder Incise Grace',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'grade' => 'SNAA',
        'latest_arrival' => false,
    ]);

    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $product->id,
        'plamod_sku' => 'snaa-sc-006-thunder-incise-grace',
        'status' => StorePreorderStatus::CLOSED,
        'deposit_percent' => 20,
        'opened_at' => now()->subDays(40),
        'closed_at' => now()->subDays(20),
    ]);

    $po = PurchaseOrder::query()->create([
        'uuid' => (string) Str::uuid(),
        'ordered_date' => now()->subDays(5)->toDateString(),
        'received_date' => now()->subDay()->toDateString(),
        'vendor' => 'Shawn',
    ]);
    PurchaseOrderItem::query()->create([
        'purchase_order_id' => $po->id,
        'product_id' => $product->id,
        'sku' => (string) $product->sku,
        'vendor' => 'Shawn',
        'qty_ordered' => 2,
        'qty_received' => 2,
        'unit_cost' => 10,
    ]);

    $productGid = 'gid://shopify/Product/99001';
    ShopifyProduct::query()->create([
        'gid' => $productGid,
        'handle' => 'snaa-thunder-incise-grace',
        'title' => 'SNAA Thunder Incise Grace',
        'status' => 'ACTIVE',
        'payload_json' => ['tags' => ['sp:store-preorder', 'mk:dept:model-kits']],
    ]);

    $resolver = app(ShopifyProductPushTagsResolver::class);
    $tags = $resolver->tagsForProductSet($product, $productGid, true, true);

    expect($tags)->not->toContain(StorefrontTag::STORE_PREORDER)
        ->and($tags)->toContain(StorefrontTag::MK_DEPT_MODEL_KITS);
});
