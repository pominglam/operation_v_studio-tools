<?php

declare(strict_types=1);

use App\DAL\StorePreorders\StorePreorderRepository;
use App\Models\Product;
use App\Models\Shopify\ShopifyProduct;
use App\Models\Shopify\ShopifyProductVariant;
use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Write\ShopifyProductPushTagsResolver;
use App\Support\Products\Storefront\ProductStorefrontClassifier;
use App\Support\Products\Storefront\StorefrontTag;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        'uuid' => (string) \Illuminate\Support\Str::uuid(),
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
        'uuid' => (string) \Illuminate\Support\Str::uuid(),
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

it('keeps the store-preorder tag when a closed offer later gets a catalog tag push', function (): void {
    $offers = Mockery::mock(StorePreorderRepository::class);
    $offers->shouldReceive('existsForProductId')->once()->with(0)->andReturn(true);

    $product = new Product([
        'sku' => '5084718',
        'description' => 'RG 1/144 GUNDAM GROUND TYPE',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'grade' => 'RG',
        'latest_arrival' => false,
    ]);
    $product->id = 0;

    $resolver = new ShopifyProductPushTagsResolver(
        app(ProductStorefrontClassifier::class),
        $offers,
    );

    $tags = $resolver->tagsForProductSet($product, null, true, true);

    expect($tags)->toContain(StorefrontTag::STORE_PREORDER)
        ->and($tags)->toContain(StorefrontTag::MK_DEPT_MODEL_KITS);
});
