<?php

declare(strict_types=1);

namespace App\Support\Shopify;

use App\Models\Product;
use App\Support\Products\ProductManufacturerNormalizer;

final class ShopifyPublicManufacturerResolver
{
    public static function forProduct(Product $product): ?string
    {
        $manufacturer = $product->getAttribute('manufacturer');

        return ProductManufacturerNormalizer::normalize(
            is_string($manufacturer) ? $manufacturer : null,
        );
    }
}
