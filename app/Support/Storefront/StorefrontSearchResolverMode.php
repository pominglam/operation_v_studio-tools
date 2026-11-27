<?php

declare(strict_types=1);

namespace App\Support\Storefront;

enum StorefrontSearchResolverMode: string
{
    case LegacyV2 = 'legacy_v2';
    case TaxonomyV3 = 'taxonomy_v3';
    case ShopifyNative = 'shopify_native';

    public function label(): string
    {
        return match ($this) {
            self::LegacyV2 => 'Current (v2 phrases + lexicon)',
            self::TaxonomyV3 => 'Taxonomy index (v3)',
            self::ShopifyNative => 'Shopify only (diagnostic)',
        };
    }

    public static function tryFromString(?string $value): self
    {
        if ($value === null || trim($value) === '') {
            return self::LegacyV2;
        }

        return self::tryFrom(trim($value)) ?? self::LegacyV2;
    }
}
