<?php

declare(strict_types=1);

namespace App\Support\MerchantCenter;

use App\Models\Product;
use App\Models\StorePreorder;
use App\Services\Products\ShopifyContentExportService;
use App\Services\StorePreorders\StorePreorderShopifyPushOverride;
use App\Support\Shopify\ShopifyPublicManufacturerResolver;
use App\Support\StorePreorders\StorePreorderStatus;

final class MerchantCenterLaunchEligibility
{
    /** @var list<string> */
    public const HIGH_CONFIDENCE_PUBLIC_BRANDS = [
        'Bandai Spirits',
        'Good Smile Company',
        'Kotobukiya',
        'SNAA',
        'Dspiae',
        'Wave',
        'Hasegawa',
    ];

    public function __construct(
        private readonly ShopifyContentExportService $contentExport,
    ) {}

    public function isOpenStorePreorder(int $productId): bool
    {
        return StorePreorder::query()
            ->where('product_id', '=', $productId)
            ->where('status', '=', StorePreorderStatus::OPEN)
            ->exists();
    }

    public function isDepositPreorderListing(
        Product $product,
        ?float $shopifyVariantPrice,
        array $shopifyTags,
    ): bool {
        if ($this->isOpenStorePreorder((int) $product->id)) {
            return true;
        }

        if (! in_array('sp:store-preorder', $shopifyTags, true)) {
            return false;
        }

        $offer = StorePreorder::query()
            ->where('product_id', '=', (int) $product->id)
            ->orderByDesc('id')
            ->first();
        if (! $offer instanceof StorePreorder) {
            return false;
        }

        $override = new StorePreorderShopifyPushOverride($offer);
        $deposit = (float) $override->price();
        $full = (float) $override->fullPrice();
        if ($shopifyVariantPrice === null) {
            return false;
        }

        return abs($shopifyVariantPrice - $deposit) < 0.02 && $full > $deposit + 0.02;
    }

    public function resolvedPublicBrand(Product $product): ?string
    {
        return ShopifyPublicManufacturerResolver::forProduct($product);
    }

    public function brandReady(Product $product): bool
    {
        $brand = $this->resolvedPublicBrand($product);

        return $brand !== null
            && in_array($brand, self::HIGH_CONFIDENCE_PUBLIC_BRANDS, true);
    }

    public function isValidGtin(string $barcode): bool
    {
        $digits = preg_replace('/\D+/', '', $barcode) ?? '';
        if (! in_array(strlen($digits), [8, 12, 13, 14], true)) {
            return false;
        }

        $check = (int) substr($digits, -1);
        $body = substr($digits, 0, -1);
        $sum = 0;
        $reverse = strrev($body);
        for ($i = 0, $len = strlen($reverse); $i < $len; $i++) {
            $n = (int) $reverse[$i];
            $sum += ($i % 2 === 0) ? $n * 3 : $n;
        }

        return ((10 - ($sum % 10)) % 10) === $check;
    }

    public function descriptionSafe(Product $product): bool
    {
        $product->loadMissing(['externalContents', 'hljExternalContent', 'plamodExternalContent']);
        $html = $this->contentExport->bodyHtmlForProduct($product);
        if (trim(strip_tags($html)) === '') {
            return false;
        }

        if (preg_match('/plamod\.com\/retailer|hlj\.com|hobbylinkjapan|fuwa\s+fuwa\s+land/i', $html)) {
            return false;
        }

        return ! preg_match('/<script|supplier_account|INTERNAL|PO-PRIVATE/i', $html);
    }

    /**
     * Never use ERP supplier vendor as public brand.
     */
    public function proposedShopifyVendor(Product $product): ?string
    {
        return $this->resolvedPublicBrand($product);
    }
}
