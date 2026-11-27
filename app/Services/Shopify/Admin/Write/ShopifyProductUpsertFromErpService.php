<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\DAL\Products\ProductRepository;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Models\Product;
use App\Services\Products\PlamodAssetFilenameService;
use App\Services\Products\ProductExportService;
use App\Services\Products\ShopifyContentExportService;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Storefront\ModelKitStorefrontIndexPokeService;
use App\Services\StorePreorders\StorePreorderShopifyPushOverride;
use App\Services\StorePreorders\StorePreorderStorefrontEligibility;
use App\Support\Products\ProductHoldQty;
use App\Support\Shopify\ShopifyProductCatalogMetafields;
use App\Support\Shopify\ShopifyProductPublicationContract;
use App\Support\Shopify\ShopifyProductTaxonomyMetafields;
use App\Support\Shopify\ShopifyPublicVendorResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ShopifyProductUpsertFromErpService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyWriteScopeGuard $scopeGuard,
        private readonly ProductExportService $exports,
        private readonly ShopifyContentExportService $contentExport,
        private readonly PlamodAssetFilenameService $assetFilenames,
        private readonly ProductRepository $products,
        private readonly ShopifyProductMirrorBySkuResolver $mirrorBySku,
        private readonly ShopifyPublishProductToAllChannelsService $publishAllChannels,
        private readonly ShopifyProductMediaService $productMedia,
        private readonly ShopifyPushImageSourceVerifier $imageSourceVerifier,
        private readonly ShopifyProductMediaProcessingWaiter $mediaWaiter,
        private readonly ShopifyProductPushTagsResolver $pushTags,
        private readonly ShopifyProductMirrorRefreshService $mirrorRefresh,
        private readonly ShopifyProductCatalogMetafields $catalogMetafields,
        private readonly ModelKitStorefrontIndexPokeService $indexPoke,
    ) {}

    /**
     * ProductSet variables for one product, without calling Shopify.
     *
     * @param  array<string, bool>  $usedHandles
     * @return array{
     *   product_uuid: string,
     *   sku: string,
     *   action: 'created'|'updated',
     *   product_set: array<string, mixed>,
     *   clear_media_gid: string|null
     * }
     */
    public function productSetInputForBulk(
        Product $product,
        ?string $tunnelBaseUrl,
        string $locationGid,
        array &$usedHandles,
        ?ShopifyProductPushOptionsDTO $options = null,
    ): array {
        $options = $options ?? ShopifyProductPushOptionsDTO::allEnabled();
        if ($options->images) {
            $this->prepareImagesForPush($product, $tunnelBaseUrl);
        }
        $this->scopeGuard->assertWriteProductsScope();
        if ($options->requiresInventoryScope() && $locationGid !== '') {
            $this->scopeGuard->assertWriteInventoryScope();
        }

        $mirror = $this->upsertableMirror($product);
        $storedHandle = is_string($product->handle) ? trim($product->handle) : '';
        $isUpdate = $mirror !== null;
        if (! $isUpdate && $storedHandle !== '' && $this->mirrorRefresh->hasLiveProductByHandle($storedHandle)) {
            throw new \InvalidArgumentException(sprintf(
                'Product %s has handle %s but no Shopify mirror (ACTIVE/DRAFT). Run product sync or pull handles first.',
                (string) $product->sku,
                $storedHandle,
            ));
        }

        if ($isUpdate && $mirror !== null) {
            $handle = $storedHandle !== '' ? $storedHandle : (string) ($mirror['shopify_handle'] ?? '');
            $productSet = $this->buildProductSet($product, $handle, $tunnelBaseUrl, $locationGid, $options, true, (string) $mirror['product_gid']);
            $productSet['id'] = $mirror['product_gid'];
            $productSet['variants'][0]['id'] = $mirror['variant_gid'];
            ShopifyProductSetPayloadValidator::assertValid($productSet);

            return [
                'product_uuid' => (string) $product->uuid,
                'sku' => (string) $product->sku,
                'action' => 'updated',
                'product_set' => $productSet,
                'clear_media_gid' => $this->shouldClearShopifyMediaOnUpdate($product, $options)
                    ? (string) $mirror['product_gid']
                    : null,
            ];
        }

        $handle = $this->exports->shopifyHandleForProduct($product, $usedHandles);
        $usedHandles[$handle] = true;
        $productSet = $this->buildProductSet($product, $handle, $tunnelBaseUrl, $locationGid, $options, false, null);
        ShopifyProductSetPayloadValidator::assertValid($productSet);

        return [
            'product_uuid' => (string) $product->uuid,
            'sku' => (string) $product->sku,
            'action' => 'created',
            'product_set' => $productSet,
            'clear_media_gid' => null,
        ];
    }

    /**
     * @return array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }|null
     */
    private function upsertableMirror(Product $product): ?array
    {
        $mirror = $this->resolveMirrorWithAutoLink($product);

        return $mirror !== null && $this->mirrorBySku->isUpsertableMirror($mirror) ? $mirror : null;
    }

    /**
     * @return array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }|null
     */
    private function resolveMirrorWithAutoLink(Product $product): ?array
    {
        $sku = (string) $product->sku;
        $mirror = $this->mirrorBySku->resolve($sku);
        if ($mirror !== null && $this->mirrorBySku->isUpsertableMirror($mirror)) {
            return $mirror;
        }

        $storedHandle = is_string($product->handle) ? trim($product->handle) : '';
        if ($storedHandle === '') {
            return $mirror;
        }

        $this->mirrorRefresh->tryLinkBySku($sku);
        $mirror = $this->mirrorBySku->resolve($sku);
        if ($mirror !== null && $this->mirrorBySku->isUpsertableMirror($mirror)) {
            return $mirror;
        }

        $this->mirrorRefresh->tryLinkByHandle($storedHandle);
        $mirror = $this->mirrorBySku->resolve($sku);
        if ($mirror !== null && $this->mirrorBySku->isUpsertableMirror($mirror)) {
            return $mirror;
        }

        return $mirror;
    }

    /**
     * @param  array<string, bool>  $usedHandles
     * @return array{
     *   product_uuid: string,
     *   sku: string,
     *   shopify_gid: string,
     *   handle: string,
     *   action: 'created'|'updated'
     * }
     */
    public function upsertFromProduct(
        Product $product,
        ?string $tunnelBaseUrl,
        string $locationGid,
        array &$usedHandles,
        ?ShopifyProductPushOptionsDTO $options = null,
    ): array {
        $options = $options ?? ShopifyProductPushOptionsDTO::allEnabled();

        if ($options->images) {
            $this->prepareImagesForPush($product, $tunnelBaseUrl);
        }

        $this->scopeGuard->assertWriteProductsScope();
        if ($options->requiresInventoryScope() && $locationGid !== '') {
            $this->scopeGuard->assertWriteInventoryScope();
        }

        $mirror = $this->resolveMirrorWithAutoLink($product);

        $isUpdate = $mirror !== null && $this->mirrorBySku->isUpsertableMirror($mirror);
        $storedHandle = is_string($product->handle) ? trim($product->handle) : '';
        $forgotStaleMirror = false;

        if ($isUpdate && $mirror !== null) {
            $updated = $this->tryUpsertExisting($product, $tunnelBaseUrl, $locationGid, $mirror, $options);
            if ($updated !== null) {
                $this->indexPoke->pokeForProduct($product);

                return $updated;
            }
            $forgotStaleMirror = true;
        }

        if ($storedHandle !== '' && ! $forgotStaleMirror && $this->mirrorRefresh->hasLiveProductByHandle($storedHandle)) {
            throw new \InvalidArgumentException(sprintf(
                'Product %s has handle %s but no Shopify mirror (ACTIVE/DRAFT). Run product sync or pull handles first.',
                (string) $product->sku,
                $storedHandle,
            ));
        }

        $created = $this->upsertCreate($product, $tunnelBaseUrl, $locationGid, $usedHandles, $options);
        $this->indexPoke->pokeForProduct($product);

        return $created;
    }

    /**
     * @param  array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }  $mirror
     * @return array{
     *   product_uuid: string,
     *   sku: string,
     *   shopify_gid: string,
     *   handle: string,
     *   action: 'updated'
     * }|null
     */
    private function tryUpsertExisting(
        Product $product,
        ?string $tunnelBaseUrl,
        string $locationGid,
        array $mirror,
        ShopifyProductPushOptionsDTO $options,
    ): ?array {
        try {
            return $this->upsertExisting($product, $tunnelBaseUrl, $locationGid, $mirror, $options);
        } catch (ShopifyGraphQlException $exception) {
            if (! str_contains($exception->getMessage(), 'Product does not exist')) {
                throw $exception;
            }
            $this->forgetStaleMirror($mirror);

            return null;
        }
    }

    /**
     * @param  array{
     *   product_gid: string,
     *   variant_gid: string,
     *   inventory_item_gid: string|null,
     *   shopify_handle: string|null,
     *   shopify_status: string|null
     * }  $mirror
     */
    private function forgetStaleMirror(array $mirror): void
    {
        $productGid = trim((string) ($mirror['product_gid'] ?? ''));
        $variantGid = trim((string) ($mirror['variant_gid'] ?? ''));
        $itemGid = trim((string) ($mirror['inventory_item_gid'] ?? ''));
        if ($variantGid !== '') {
            DB::table('shopify_product_variants')->where('gid', $variantGid)->delete();
        }
        if ($itemGid !== '') {
            DB::table('shopify_inventory_levels')->where('inventory_item_gid', $itemGid)->delete();
            DB::table('shopify_inventory_items')->where('gid', $itemGid)->delete();
        }
        if ($productGid !== '') {
            DB::table('shopify_product_variants')->where('product_gid', $productGid)->delete();
            DB::table('shopify_products')->where('gid', $productGid)->delete();
        }
    }

    private function upsertExisting(
        Product $product,
        ?string $tunnelBaseUrl,
        string $locationGid,
        array $mirror,
        ShopifyProductPushOptionsDTO $options,
    ): array {
        $handle = is_string($product->handle) && trim($product->handle) !== ''
            ? trim($product->handle)
            : (string) ($mirror['shopify_handle'] ?? '');

        $productSet = $this->buildProductSet($product, $handle, $tunnelBaseUrl, $locationGid, $options, true, (string) $mirror['product_gid']);
        $productSet['id'] = $mirror['product_gid'];
        $productSet['variants'][0]['id'] = $mirror['variant_gid'];

        if ($this->shouldClearShopifyMediaOnUpdate($product, $options)) {
            $this->productMedia->clearExistingMedia((string) $mirror['product_gid']);
        }

        $payload = $this->executeProductSet($product, $handle, $productSet, 'update', $options, $locationGid);

        return [
            'product_uuid' => (string) $product->uuid,
            'sku' => (string) $product->sku,
            'shopify_gid' => $payload['shopify_gid'],
            'handle' => $payload['handle'],
            'action' => 'updated',
        ];
    }

    /**
     * @param  array<string, bool>  $usedHandles
     * @return array{
     *   product_uuid: string,
     *   sku: string,
     *   shopify_gid: string,
     *   handle: string,
     *   action: 'created'
     * }
     */
    private function upsertCreate(
        Product $product,
        ?string $tunnelBaseUrl,
        string $locationGid,
        array &$usedHandles,
        ShopifyProductPushOptionsDTO $options,
    ): array {
        $handle = $this->exports->shopifyHandleForProduct($product, $usedHandles);
        $usedHandles[$handle] = true;

        $productSet = $this->buildProductSet($product, $handle, $tunnelBaseUrl, $locationGid, $options, false, null);
        $payload = $this->executeProductSet($product, $handle, $productSet, 'create', $options, $locationGid);

        $product->handle = $payload['handle'];
        $this->products->save($product);

        return [
            'product_uuid' => (string) $product->uuid,
            'sku' => (string) $product->sku,
            'shopify_gid' => $payload['shopify_gid'],
            'handle' => $payload['handle'],
            'action' => 'created',
        ];
    }

    /**
     * @return array{shopify_gid: string, handle: string}
     */
    private function executeProductSet(
        Product $product,
        string $handle,
        array $productSet,
        string $mode,
        ShopifyProductPushOptionsDTO $options,
        string $locationGid,
    ): array {
        $startedAt = microtime(true);
        Log::channel('shopify')->info('shopify.write.product_set.start', [
            'sku' => (string) $product->sku,
            'handle' => $handle,
            'mode' => $mode,
            'images' => count(is_array($productSet['files'] ?? null) ? $productSet['files'] : []),
            'quantities' => $options->quantities,
        ]);

        ShopifyProductSetPayloadValidator::assertValid($productSet);

        $files = is_array($productSet['files'] ?? null) ? $productSet['files'] : [];
        if ($options->images && $files !== []) {
            $this->imageSourceVerifier->assertReachable($files);
        }

        $response = $this->client->query(ShopifyAdminGraphQlMutations::PRODUCT_SET, [
            'synchronous' => true,
            'productSet' => $productSet,
        ]);

        Log::channel('shopify')->info('shopify.write.product_set.finish', [
            'sku' => (string) $product->sku,
            'mode' => $mode,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        $payload = is_array($response['data']['productSet'] ?? null) ? $response['data']['productSet'] : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('Shopify productSet returned no payload.');
        }

        /** @var array<int, array{field?:mixed, message?:mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = [];
            foreach ($userErrors as $error) {
                $message = is_string($error['message'] ?? null) ? trim($error['message']) : '';
                if ($message !== '') {
                    $messages[] = $message;
                }
            }

            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'Shopify productSet returned user errors.',
            );
        }

        $created = is_array($payload['product'] ?? null) ? $payload['product'] : null;
        $shopifyGid = is_string($created['id'] ?? null) ? trim($created['id']) : '';
        $createdHandle = is_string($created['handle'] ?? null) ? trim($created['handle']) : '';
        if ($shopifyGid === '' || $createdHandle === '') {
            throw new ShopifyGraphQlException('Shopify productSet succeeded without product id/handle.');
        }

        if ($options->salesChannels || $options->publishStatus) {
            $this->publishAllChannels->publishWhenEligible($product, $shopifyGid);
        }

        if ($options->images && $files !== []) {
            $this->mediaWaiter->waitForReady($shopifyGid, count($files));
        }

        $inventoryLocationGid = $options->quantities ? $locationGid : null;
        $this->mirrorRefresh->refreshByProductGid($shopifyGid, $inventoryLocationGid);

        return [
            'shopify_gid' => $shopifyGid,
            'handle' => $createdHandle,
        ];
    }

    /**
     * @param  array<string, mixed>  $productSet
     */
    private function buildProductSet(
        Product $product,
        string $handle,
        ?string $tunnelBaseUrl,
        string $locationGid,
        ShopifyProductPushOptionsDTO $options,
        bool $isUpdate,
        ?string $existingProductGid,
    ): array {
        $files = $options->images
            ? $this->contentExport->productSetFilesForProduct($product, $tunnelBaseUrl)
            : [];

        if (
            $options->images
            && $files === []
            && $this->hasShopifyEnabledImageAssets($product)
            && ! $this->contentExport->shopifyImagesBlockedOnlyBySize($product)
        ) {
            throw new \InvalidArgumentException(sprintf(
                'Product %s has Shopify-enabled images but none are readable on disk.',
                (string) $product->sku,
            ));
        }

        $variant = [
            'optionValues' => [
                [
                    'optionName' => 'Title',
                    'name' => 'Default Title',
                ],
            ],
        ];

        $storePreorder = StorePreorderShopifyPushOverride::forProduct($product);

        if ($options->price || ! $isUpdate) {
            $variant['price'] = $storePreorder?->price() ?? $this->requireSellingPrice($product);
        }

        if ($options->info || ! $isUpdate) {
            $variant['sku'] = (string) $product->sku;
            $barcode = is_string($product->barcode) ? trim($product->barcode) : '';
            if ($barcode !== '') {
                $variant['barcode'] = $barcode;
            }
        }

        if ($storePreorder !== null && $options->quantities) {
            $storePreorder->applyInventory($variant, $locationGid);
        } elseif ($options->quantities && $locationGid !== '') {
            $variant['inventoryItem'] = ['tracked' => true];
            $variant['inventoryQuantities'] = [
                [
                    'locationId' => $locationGid,
                    'name' => 'available',
                    'quantity' => ProductHoldQty::sellableForProduct($product),
                ],
            ];
        } elseif (! $isUpdate) {
            // Content-only create still tracks stocked catalog SKUs; qty follows via Apply received.
            // Store preorders keep uncapped = untracked even when quantities are skipped.
            if ($storePreorder !== null) {
                $storePreorder->applyInventory($variant, $locationGid);
            } else {
                $variant['inventoryItem'] = ['tracked' => true];
            }
        }

        if ($options->images && $files !== []) {
            $variant['file'] = $files[0];
        }

        $productSet = [
            'variants' => [$variant],
            'productOptions' => $this->defaultProductOptions(),
        ];

        $shopifyTitle = $storePreorder?->shopifyTitle((string) $product->description)
            ?? (string) $product->description;

        if (! $isUpdate) {
            $productSet['handle'] = $handle;
            $productSet['title'] = $shopifyTitle;
        }

        if ($options->info || ! $isUpdate) {
            $productSet['title'] = $shopifyTitle;
            $prefix = $storePreorder?->descriptionPrefixHtml() ?? '';
            $productSet['descriptionHtml'] = $prefix.$this->contentExport->bodyHtmlForProduct($product);
            // Open / never-received shells use Pre-order. Graduated (closed + PO-received) kits
            // must not keep a stale Pre-order type or listings stay on Preorder closed.
            $exposeStorePreorder = app(StorePreorderStorefrontEligibility::class)
                ->shouldExposeAsStorePreorder($product);
            $productType = $exposeStorePreorder
                ? 'Pre-order'
                : trim((string) ($product->type ?? ''));
            if ($productType !== '' && strcasecmp($productType, 'Pre-order') === 0 && ! $exposeStorePreorder) {
                $productType = '';
            }
            if ($productType !== '') {
                $productSet['productType'] = $productType;
            } elseif ($isUpdate && ! $exposeStorePreorder) {
                $productSet['productType'] = trim((string) ($product->department ?? 'Model Kit'));
            }

            $publicVendor = ShopifyPublicVendorResolver::forProduct($product);
            if ($publicVendor !== null) {
                ShopifyProductPublicationContract::assertPublicVendor($publicVendor, 'productSet.vendor');
                $productSet['vendor'] = $publicVendor;
            }
        }

        if ($options->info || ! $isUpdate) {
            $pushTags = $this->pushTags->tagsForProductSet(
                $product,
                $existingProductGid,
                $isUpdate,
                $options->info,
            );
            if ($pushTags !== null) {
                $productSet['tags'] = $pushTags;
            }
        }

        if ($options->info || ! $isUpdate) {
            $metafields = ShopifyProductTaxonomyMetafields::forProductSet($product);
            $metafields = [...$metafields, ...$this->catalogMetafields->forProductSet($product)];
            // Open offers (and closed never-received shells) keep deposit metafields.
            // Closed + PO-received kits graduate to retail; do not rewrite preorder metafields.
            if (app(StorePreorderStorefrontEligibility::class)->shouldExposeAsStorePreorder($product)) {
                $offerMetafields = StorePreorderShopifyPushOverride::forAnyProduct($product);
                if ($offerMetafields !== null) {
                    $metafields = [...$metafields, ...$offerMetafields->metafields()];
                }
            }
            if ($metafields !== []) {
                $productSet['metafields'] = $metafields;
            }
        }

        if ($options->publishStatus || ! $isUpdate) {
            $productSet['status'] = $this->exports->shopifyStatusEnumForProduct($product);
        }

        if ($options->images && $files !== []) {
            $productSet['files'] = $files;
        }

        return $productSet;
    }

    private function shouldClearShopifyMediaOnUpdate(Product $product, ShopifyProductPushOptionsDTO $options): bool
    {
        if ($options->images) {
            return true;
        }

        if (! $product->relationLoaded('shopifyImageAssets')) {
            $product->load('shopifyImageAssets');
        }

        return ! $this->hasShopifyEnabledImageAssets($product);
    }

    private function prepareImagesForPush(Product $product, ?string $tunnelBaseUrl): void
    {
        $tunnelBaseUrl = is_string($tunnelBaseUrl) ? trim($tunnelBaseUrl) : '';
        if ($tunnelBaseUrl === '') {
            throw new \InvalidArgumentException(sprintf(
                'Product %s: image push requires the Cloudflare tunnel to be running.',
                (string) $product->sku,
            ));
        }

        $this->assetFilenames->renameImageAssetsForProductUuid((string) $product->uuid);
        $product->load('shopifyImageAssets');
    }

    private function hasShopifyEnabledImageAssets(Product $product): bool
    {
        $assets = $product->shopifyImageAssets?->all() ?? [];

        return $assets !== [];
    }

    private function requireSellingPrice(Product $product): string
    {
        $selling = $product->sellingPrice?->selling_price;
        $price = is_string($selling) ? trim($selling) : '';
        if ($price === '') {
            throw new \InvalidArgumentException(sprintf('Product %s is missing selling price.', (string) $product->sku));
        }

        return $price;
    }

    /**
     * Shopify requires productOptions whenever variants (with optionValues) are sent,
     * including partial updates on existing products.
     *
     * @return array<int, array{name: string, values: array<int, array{name: string}>}>
     */
    private function defaultProductOptions(): array
    {
        return [
            [
                'name' => 'Title',
                'values' => [
                    ['name' => 'Default Title'],
                ],
            ],
        ];
    }
}
