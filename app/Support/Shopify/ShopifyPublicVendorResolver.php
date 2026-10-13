<?php

declare(strict_types=1);

namespace App\Support\Shopify;

use App\Models\Product;

/**
 * Public Shopify Vendor for Google free listings — resolver-backed only.
 * Never reads products.vendor (supplier) or products.brand (legacy).
 */
final class ShopifyPublicVendorResolver
{
    public static function forProduct(Product $product): ?string
    {
        return ShopifyPublicManufacturerResolver::forProduct($product);
    }
}
