<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use App\Models\Product;
use App\Services\MerchantCenter\Exceptions\MerchantCenterDirectFeedGenerationException;
use App\Services\Products\ShopifyContentExportService;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;

final class MerchantCenterDirectFeedGate
{
    public function __construct(
        private readonly MerchantCenterLaunchEligibility $eligibility,
        private readonly ShopifyContentExportService $contentExport,
    ) {}

    /**
     * @param  array<string, string>  $row
     * @param  array{
     *   title: string,
     *   handle: string,
     *   vendor: string,
     *   tags: list<string>,
     *   image_url: string,
     *   image_width: int|null,
     *   image_height: int|null,
     *   price: float,
     *   barcode: string,
     *   inventory_quantity: int,
     * }  $snapshot
     */
    public function assertEligible(Product $product, array $row, array $snapshot): void
    {
        if ($this->eligibility->isOpenStorePreorder((int) $product->id)) {
            throw new MerchantCenterDirectFeedGenerationException('open_deposit_preorder_excluded');
        }

        if ($this->eligibility->isDepositPreorderListing($product, $snapshot['price'], $snapshot['tags'])) {
            throw new MerchantCenterDirectFeedGenerationException('deposit_preorder_price_excluded');
        }

        if (! $this->eligibility->descriptionSafe($product)) {
            throw new MerchantCenterDirectFeedGenerationException('description_not_safe');
        }

        $brand = $this->resolvePublicBrand($row, $snapshot);
        if (! in_array($brand, MerchantCenterLaunchEligibility::HIGH_CONFIDENCE_PUBLIC_BRANDS, true)) {
            throw new MerchantCenterDirectFeedGenerationException('brand_not_high_confidence');
        }

        $gtin = $snapshot['barcode'] !== '' ? $snapshot['barcode'] : $row['gtin'];
        if (! $this->eligibility->isValidGtin($gtin)) {
            throw new MerchantCenterDirectFeedGenerationException('invalid_gtin');
        }

        if ($snapshot['image_url'] === '' || ! str_starts_with($snapshot['image_url'], 'https://')) {
            throw new MerchantCenterDirectFeedGenerationException('missing_public_image');
        }

        if ($snapshot['price'] <= 0) {
            throw new MerchantCenterDirectFeedGenerationException('missing_price');
        }

        $html = $this->contentExport->bodyHtmlForProduct($product);
        $description = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');
        if ($description === '') {
            throw new MerchantCenterDirectFeedGenerationException('empty_description');
        }
    }

    /**
     * @param  array<string, string>  $row
     * @param  array{vendor: string, ...}  $snapshot
     */
    public function resolvePublicBrand(array $row, array $snapshot): string
    {
        $proposed = trim($row['proposed_shopify_vendor']);
        $shopifyVendor = trim($snapshot['vendor']);
        if ($shopifyVendor !== ''
            && in_array($shopifyVendor, MerchantCenterLaunchEligibility::HIGH_CONFIDENCE_PUBLIC_BRANDS, true)
        ) {
            return $shopifyVendor;
        }

        return $proposed;
    }
}
